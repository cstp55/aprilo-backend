<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MarketingLead;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PublicWebsiteLeadController extends Controller
{
    protected function ensureLeadsTable(): void
    {
        if (Schema::hasTable('marketing_leads')) {
            return;
        }

        try {
            Schema::create('marketing_leads', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->string('name', 120);
                $table->string('phone', 30)->nullable()->index();
                $table->string('email', 150)->nullable()->index();
                $table->string('company_name', 150)->nullable();
                $table->string('status', 30)->default('lead')->index();
                $table->string('target_product', 100)->nullable();
                $table->string('preferred_channel', 20)->default('whatsapp');
                $table->timestamp('last_contacted_at')->nullable();
                $table->string('last_campaign_name', 150)->nullable();
                $table->text('conversion_notes')->nullable();
                $table->json('tags')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->index(['status', 'target_product']);
            });
        } catch (\Throwable $e) {
            Log::warning('PublicWebsiteLeadController schema check warning: ' . $e->getMessage());
        }
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureLeadsTable();

        $validated = $request->validate([
            'firestore_id' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'mobile' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'product_interest' => ['nullable', 'string', 'max:100'],
            'current_operation' => ['nullable', 'string', 'max:120'],
            'operation_scale' => ['nullable', 'string', 'max:120'],
            'campaign_offer' => ['nullable', 'string', 'max:150'],
            'intent' => ['nullable', 'string', 'max:80'],
            'vertical' => ['nullable', 'string', 'max:80'],
            'preferred_demo_datetime' => ['nullable', 'string', 'max:80'],
            'page_url' => ['nullable', 'string', 'max:500'],
            'how_found' => ['nullable', 'string', 'max:200'],
            'acquisition_channel' => ['nullable', 'string', 'max:100'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:120'],
            'visitor_country' => ['nullable', 'string', 'max:100'],
            'device_type' => ['nullable', 'string', 'max:40'],
            'demo_env_url' => ['nullable', 'string', 'max:500'],
            'fast_whatsapp_url' => ['nullable', 'string', 'max:1000'],
            'requirement' => ['nullable', 'string', 'max:3000'],
            'source' => ['nullable', 'string', 'max:150'],
        ]);

        $rawPhone = (string) ($validated['mobile'] ?? $validated['phone'] ?? '');
        $digits = preg_replace('/\D+/', '', $rawPhone) ?: '';
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }
        $normalizedPhone = strlen($digits) >= 7 ? $digits : null;

        $firestoreId = ! empty($validated['firestore_id']) ? trim($validated['firestore_id']) : null;
        $product = trim((string) ($validated['product_interest'] ?? 'General Demo Inquiry'));
        $operation = trim((string) ($validated['current_operation'] ?? 'Not specified'));
        $scale = trim((string) ($validated['operation_scale'] ?? ''));
        $offer = trim((string) ($validated['campaign_offer'] ?? ''));
        $source = trim((string) ($validated['source'] ?? 'apriloinfotech.com'));
        $company = trim((string) ($validated['company'] ?? ''));
        $city = trim((string) ($validated['city'] ?? ''));
        if ($company === '' || strtolower($company) === 'not specified') {
            $company = $city !== '' ? $city : null;
        } elseif ($city !== '' && ! str_contains(strtolower($company), strtolower($city))) {
            $company = mb_substr("{$company} ({$city})", 0, 150);
        }

        $notesParts = array_filter([
            $offer !== '' ? "Offer: {$offer}" : null,
            $operation !== '' && $operation !== 'Not specified' ? "Operating: {$operation}" . ($scale !== '' ? " ({$scale})" : '') : null,
            ! empty($validated['preferred_demo_datetime']) ? 'Demo Slot: ' . $validated['preferred_demo_datetime'] : null,
            ! empty($validated['requirement']) ? 'Requirement: ' . $validated['requirement'] : null,
            "Source: {$source}",
        ]);
        $notes = implode(' | ', $notesParts);

        $tags = array_values(array_unique(array_filter([
            'website_lead',
            str_contains(strtolower($offer), '6 month') || str_contains(strtolower($offer), 'christmas') ? 'christmas_6m_free' : null,
            ! empty($validated['intent']) ? strtolower($validated['intent']) : null,
            ! empty($validated['vertical']) ? strtolower($validated['vertical']) : null,
        ])));

        $metadata = [
            'firestore_id' => $firestoreId,
            'current_operation' => $operation,
            'operation_scale' => $scale,
            'city' => $city,
            'campaign_offer' => $offer,
            'intent' => $validated['intent'] ?? null,
            'vertical' => $validated['vertical'] ?? null,
            'preferred_demo_datetime' => $validated['preferred_demo_datetime'] ?? null,
            'how_found' => $validated['how_found'] ?? null,
            'acquisition_channel' => $validated['acquisition_channel'] ?? null,
            'utm_source' => $validated['utm_source'] ?? null,
            'utm_medium' => $validated['utm_medium'] ?? null,
            'utm_campaign' => $validated['utm_campaign'] ?? null,
            'visitor_country' => $validated['visitor_country'] ?? null,
            'device_type' => $validated['device_type'] ?? null,
            'demo_env_url' => $validated['demo_env_url'] ?? null,
            'fast_whatsapp_url' => $validated['fast_whatsapp_url'] ?? null,
            'source' => $source,
            'page_url' => $validated['page_url'] ?? null,
            'synced_at' => now()->toIso8601String(),
        ];

        $existing = null;
        if ($firestoreId) {
            $existing = MarketingLead::query()
                ->whereJsonContains('metadata->firestore_id', $firestoreId)
                ->orWhere('metadata->firestore_id', $firestoreId)
                ->first();
        }

        if (! $existing && ! empty($validated['email'])) {
            $existing = MarketingLead::query()
                ->where('email', mb_strtolower(trim($validated['email'])))
                ->where('target_product', mb_substr($product, 0, 100))
                ->where('created_at', '>=', now()->subHours(6))
                ->first();
        }

        $payload = [
            'name' => mb_substr(trim($validated['name']), 0, 120),
            'phone' => $normalizedPhone,
            'email' => mb_strtolower(trim($validated['email'])),
            'company_name' => $company ? mb_substr($company, 0, 150) : null,
            'target_product' => mb_substr($product, 0, 100),
            'preferred_channel' => $normalizedPhone ? 'whatsapp' : 'email',
            'last_campaign_name' => mb_substr($offer !== '' ? $offer : $source, 0, 150),
            'conversion_notes' => $notes,
            'tags' => $tags,
            'metadata' => $metadata,
        ];

        if ($existing) {
            $existing->update($payload);
            $lead = $existing;
        } else {
            $payload['status'] = 'lead';
            $lead = MarketingLead::query()->create($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Campaign inquiry stored in database and visible in Admin Dashboard.',
            'data' => [
                'id' => $lead->id,
                'firestore_id' => $firestoreId,
                'name' => $lead->name,
                'target_product' => $lead->target_product,
                'status' => $lead->status,
            ],
        ], 201);
    }
}
