<?php

namespace App\Services\Sales;

use App\Models\EcommerceConnection;
use App\Models\Sales\SalesDeal;

class SalesCommerceSyncService
{
    public function __construct(
        private readonly SalesInboundService $inbound,
        private readonly SalesAutomationEngine $automation,
    ) {}

    public function verifyShopifyHmac(string $rawBody, ?string $hmacHeader, string $secret): bool
    {
        if (! $hmacHeader || $secret === '') {
            return false;
        }
        $calculated = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        return hash_equals($calculated, $hmacHeader);
    }

    /**
     * Ingests a Shopify checkout/order event (abandoned cart or placed order)
     * into Aprilo Sales + fires matching visual automation rules.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handleShopifyEvent(string $organizationId, string $topic, array $payload): array
    {
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $name = trim(((string) ($customer['first_name'] ?? '')).' '.((string) ($customer['last_name'] ?? ''))) ?: 'Shopify Shopper';
        $phone = $payload['phone'] ?? $customer['phone'] ?? null;
        $email = $payload['email'] ?? $customer['email'] ?? null;
        $orderValue = (int) round((float) ($payload['total_price'] ?? 0));
        $externalId = 'shopify_'.$topic.'_'.($payload['id'] ?? uniqid());

        $isAbandoned = str_contains($topic, 'checkout');
        $trigger = $isAbandoned ? 'cart.abandoned' : 'order.placed';
        $message = $isAbandoned
            ? sprintf('Abandoned Shopify cart worth ₹%s. Needs checkout assistance.', number_format($orderValue))
            : sprintf('Placed Shopify order #%s worth ₹%s.', (string) ($payload['order_number'] ?? $payload['id'] ?? ''), number_format($orderValue));

        $inboundRes = $this->inbound->process([
            'organization_id' => $organizationId,
            'channel' => $phone ? 'whatsapp' : 'webhook',
            'phone' => is_string($phone) ? $phone : null,
            'email' => is_string($email) ? $email : null,
            'sender_name' => $name,
            'body' => $message,
            'external_message_id' => $externalId,
        ]);

        if (! empty($inboundRes['deal_id']) && $orderValue > 0) {
            SalesDeal::where('organization_id', $organizationId)
                ->where('id', $inboundRes['deal_id'])
                ->update(['estimated_value' => $orderValue]);
        }

        $autoRes = $this->automation->evaluate($organizationId, $trigger, [
            'platform' => 'shopify',
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'order_value' => $orderValue,
            'deal_id' => $inboundRes['deal_id'] ?? null,
            'conversation_id' => $inboundRes['conversation_id'] ?? null,
            'lead_score' => $inboundRes['lead_score'] ?? 0,
        ]);

        EcommerceConnection::where('organization_id', $organizationId)
            ->where('platform', 'shopify')
            ->update(['last_synced_at' => now()]);

        return [
            'platform' => 'shopify',
            'trigger' => $trigger,
            'inbound' => $inboundRes,
            'automation' => $autoRes,
        ];
    }

    /**
     * Ingests a Magento 2 order or abandoned quote event into Aprilo Sales.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handleMagentoEvent(string $organizationId, array $payload): array
    {
        $event = (string) ($payload['event'] ?? 'order.placed');
        $name = (string) ($payload['customer_name'] ?? 'Magento Customer');
        $phone = isset($payload['customer_phone']) ? (string) $payload['customer_phone'] : null;
        $email = isset($payload['customer_email']) ? (string) $payload['customer_email'] : null;
        $orderValue = (int) round((float) ($payload['grand_total'] ?? 0));
        $refId = (string) ($payload['increment_id'] ?? $payload['quote_id'] ?? uniqid());

        $trigger = $event === 'quote_abandoned' ? 'cart.abandoned' : 'order.placed';
        $message = $trigger === 'cart.abandoned'
            ? sprintf('Abandoned Magento 2 cart #%s worth ₹%s.', $refId, number_format($orderValue))
            : sprintf('Placed Magento 2 order #%s worth ₹%s.', $refId, number_format($orderValue));

        $inboundRes = $this->inbound->process([
            'organization_id' => $organizationId,
            'channel' => $phone ? 'whatsapp' : 'webhook',
            'phone' => $phone,
            'email' => $email,
            'sender_name' => $name,
            'body' => $message,
            'external_message_id' => 'magento_'.$event.'_'.$refId,
        ]);

        if (! empty($inboundRes['deal_id']) && $orderValue > 0) {
            SalesDeal::where('organization_id', $organizationId)
                ->where('id', $inboundRes['deal_id'])
                ->update(['estimated_value' => $orderValue]);
        }

        $autoRes = $this->automation->evaluate($organizationId, $trigger, [
            'platform' => 'magento2',
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'order_value' => $orderValue,
            'deal_id' => $inboundRes['deal_id'] ?? null,
            'conversation_id' => $inboundRes['conversation_id'] ?? null,
            'lead_score' => $inboundRes['lead_score'] ?? 0,
        ]);

        EcommerceConnection::where('organization_id', $organizationId)
            ->where('platform', 'magento2')
            ->update(['last_synced_at' => now()]);

        return [
            'platform' => 'magento2',
            'trigger' => $trigger,
            'inbound' => $inboundRes,
            'automation' => $autoRes,
        ];
    }
}
