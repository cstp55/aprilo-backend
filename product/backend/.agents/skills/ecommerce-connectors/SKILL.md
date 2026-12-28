---
name: ecommerce-connectors
description: Conventions for bi-directional store & POS connectors (Magento 2, Shopify, WooCommerce, TradeFlow, Aprilo POS): driver interfaces, encrypted credentials, signed webhooks, idempotency, and sync health telemetry.
---

# E-Commerce & POS Connectors Skill

## 1. Unified Driver Architecture
Implement all external & internal store integrations behind `App\Services\Commerce\Connectors\StoreConnectorInterface`:
- `testConnection(StoreConnection $conn): array`
- `pullCatalog(StoreConnection $conn, ?Carbon $since = null): SyncResult`
- `pushProduct(StoreConnection $conn, CommerceProduct $product): array`
- `pushInventory(StoreConnection $conn, string $sku, int $qty): array`
- `pullOrders(StoreConnection $conn, ?Carbon $since = null): SyncResult`
- `verifyWebhook(Request $request, StoreConnection $conn): bool`

## 2. Supported Drivers
- **Magento 2:** REST `/rest/V1/products`, GraphQL, and Aprilo Magento 2 extension webhooks.
- **Shopify:** Admin GraphQL API + `X-Shopify-Hmac-Sha256` webhook verification.
- **WooCommerce:** REST v3 + `X-WC-Webhook-Signature` verification.
- **TradeFlow & Aprilo POS:** Native first-party real-time sync (stock deduction on POS sale, instant price & order updates).

## 3. Reliability & Security Rules
- Store API tokens/secrets using Laravel `encrypted` casts — NEVER log raw credentials.
- Use `idempotency_key` on every inbound order webhook to prevent duplicate order creation.
- Log every sync run (`started_at`, `completed_at`, `items_synced`, `items_failed`, `error_summary`) so L1/L2 Support Ops can diagnose and 1-click retry failures.
