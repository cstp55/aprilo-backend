# Aprilo Commerce OS: CTO Audit and Phase 1 Contracts

Author: `aprilo-cto-architect` (division `aprilo-ecommerce`). Status: DRAFT for `aprilo-ecommerce-ceo` and `aprilo-group-ceo` review. Docs only: no migrations or source were created or changed.

---
## A. Audit findings (read-only)

### A.1 What exists

| Area | Artifacts | Notes |
|---|---|---|
| Admin e-commerce (Blade, web) | `Admin/EcommerceAdminController`; web routes `admin/ecommerce/*` (`web.php:107-118`) | dashboard, platforms, products, orders, licenses, sync, embeddings |
| Tables | `ecommerce_connections`, `_licenses`, `_products`, `_orders`, `_sync_logs` (`2026_08_08_000001_create_ecommerce_tables`) | UUID PKs, `organization_id` FK cascade |
| Plugin license API | `POST /api/ecommerce/license/validate` (`api.php:50`, closure, unauthenticated) | validates `EcommerceLicense` by key + domain |
| Sales commerce (separate module) | `Api/V1/Sales/SalesCommerceController`, `Services/Sales/SalesCommerceSyncService`; routes `v1/sales/commerce/connections` (auth), `v1/sales/catalog`, `v1/sales/webhooks/{shopify,magento}/{organizationId}` | Magento webhook auth is `X-Aprilo-Key` against `SalesChannel.inbound_webhook_key`. Shopify HMAC handling must be verified by QA (not reviewed in depth). |
| Invoice | `Models/Invoice` (UUID, `organization_id`, `payments()`), `Admin/InvoiceController`, `invoices` table (+ `2026_11_07_000002` rich details); `generateNumber()` | It is Aprilo's own SaaS billing invoice (plans/GST). It is not a merchant sales invoice. |
| WhatsApp | `Services/WhatsAppCloudApi` (`approvedTemplates`, `send(campaign, recipient)`, `sendCustomText`, `getSettings`, `enableCalling`); `WhatsAppCampaign`, `WhatsAppCampaignRecipient`, `Admin/WhatsAppCampaignController`, job `SendWhatsAppCampaignRecipient`; `Services/Support/Channels/WhatsAppSupportChannelAdapter`; webhooks `api/webhooks/support/whatsapp` and `v1/sales/webhooks/whatsapp/{org}` | `WhatsAppCloudApi` is bound to campaign models and appears to use platform-level or org-settings credentials (confirm). It is not a generic per-merchant sender. |
| TradeFlow / POS | No dedicated modules found in `app/`, `routes/` or `database/migrations` (grep for tradeflow/pos returned only unrelated hits) | They are net-new. Phase 1 can only define the connector contract. |
| Shared catalog | `Models/Product` -> `products` table (`2026_09_22_000001`) | This is the Aprilo SaaS product catalog (with `Plan`). It is NOT a merchant catalog. Do not reuse or extend it. |

### A.2 Gaps and defects

1. **Sync is simulated.** `syncProducts`, `syncOrders` and `refreshEmbeddings` only write a fake "success" `EcommerceSyncLog` (`items_processed = count()+3`). No platform API is called, and `last_synced_at` is bumped regardless. This is misleading and must be replaced by real connectors, not patched.
2. **Credentials are stored in plaintext.** `api_key`, `api_secret` and `access_token` are `text` columns. `EcommerceConnection` has no `encrypted` casts and no `$hidden`. Anyone who can read the table or serialize the model gets live store credentials. `storePlatform` also sets `status=connected` without verifying credentials.
3. **`storePlatform` mass-assigns validated input** and then overrides `auto_sync_enabled` with `has()`. The `updateOrCreate` key is `(org, platform, store_url)`, but there is no DB unique index on it.
4. **Tenant scoping is manual per query.** No global scope or trait. It is applied correctly in this controller (`where organization_id` plus `abort_unless` on route-bound models, which return 404). One missed `where` would leak data across tenants. The unauthenticated license endpoint returns data keyed only by license key.
5. **Authorization.** `authorizeEcommerce` uses `ecommerce.dashboard.view` or `isEcommerceAdmin()`. There are no granular permissions (catalog.write, connector.manage, webhook.rotate).
6. **No idempotency or webhook-event ledger.** Webhooks (`v1/sales/webhooks/*`) process directly, with no dedupe, replay protection or event storage.
7. **No variants, attributes, offers or multi-currency.** `ecommerce_products` is flat: `price` decimal(10,2), `inventory_quantity`, `raw_data`, and `embedding` stored as JSON (not scalable for vector search).
8. **`ecommerce_orders` is customer-PII heavy** (`customer_email`, name, `raw_data`) with no retention policy.
9. **Naming collision risk.** `/api/v1/commerce/*` is free, but `v1/sales/commerce/connections` exists in the Sales module. Do not move or duplicate it. Commerce OS connectors supersede it only after a migration ADR.
10. **No tests for any of the above** (no `tests/Feature/Commerce` yet).

### A.3 Reuse points (read-only, via public methods)
- `Organization` (slug, settings, `hasActiveProductCategory('ecommerce')`), `User::hasPermission`, `Role`/`Permission`, `Subscription`/`Plan` for entitlement and limits.
- `RazorpayPaymentLinkService` for payment links on carts and orders (growth-crm-agent).
- `WhatsAppCloudApi::sendCustomText` and the `WhatsAppSupportChannelAdapter` pattern for outbound messages. Prefer a Commerce-owned adapter class that calls these publicly, rather than editing them.
- `AuditLogger` for connector and secret events.
- `GeminiAiProvider`/`LocalAiProvider` and `DocumentParser` for the AI SKU importer.
- `Invoice` only for Aprilo's own billing of merchants. Merchant sales invoices need `commerce_invoices` (proposed Phase 2), or a read-only link to order totals in Phase 1.
- Existing `ecommerce_*` tables remain as the Phase 0 legacy store, **read-only**. A backfill into `commerce_*` is done by a Commerce-owned command (no change to the legacy tables).

### A.4 Risks to `aprilo-hr` and `aprilo-chatbot`

| Shared item | Risk | Mitigation |
|---|---|---|
| `organizations`, `users`, `roles`, `permissions` | New permission rows (`commerce.*`) are inserted into shared tables | **Needs sign-off** (S1). Prefer a seeder that only inserts rows (no schema change). |
| `routes/api.php`, `routes/web.php` (single shared files) | Route ordering, middleware and `throttle` collisions; merge conflicts with HR (`web.php` is HR-heavy) | Add ONE `require` of `routes/commerce.php` (S2). Never edit HR route blocks. |
| `WhatsAppCloudApi` / support webhooks | Hooking commerce events into `api/webhooks/support/whatsapp` would affect the chatbot's WhatsApp pipeline | Do not touch. Commerce WhatsApp inbound gets its own webhook path (Phase 2), and Phase 1 is outbound only. |
| `Product`/`Plan`/`Subscription` | Mixing merchant catalog into `products` would corrupt SaaS billing | Never. Use `commerce_catalog_products`. |
| `Invoice` / Razorpay webhook (`api/webhooks/razorpay`) | Shared handler; any change affects HR/Chatbot billing | Do not touch. Subscribe to a Laravel event only if the owner publishes one (cross-department request). |
| Queue / scheduler | New sync jobs may starve HR/chatbot jobs | Dedicated queue `commerce` and a separate worker (ops note). |
| `AuditLogger` | Writing high-volume rows | Log only security events (secrets, rotations). |
| DB FKs | New tables reference `organizations(id)` and `users(id)` (UUID) | Additive FKs only. `ON DELETE CASCADE` mirrors the existing ecommerce tables. |

---
## B. Phase 1 MySQL schema (additive only, proposal, NOT created)

Conventions: UUID PKs (`HasUuids`), `organization_id` UUID FK to `organizations(id)` on every table, `utf8mb4`, soft deletes only where noted, no ALTER on any existing table. Secrets use Laravel `encrypted` casts (app-key AES-256) stored in `text` columns, with `key_version` for rotation. Money is stored as integer minor units plus an ISO-4217 currency. Suggested filenames use the `2026_12_xx_` prefix, one concern per migration, each with a reversible `down()` that drops only its own table.

```php
// 2026_12_22_000001_create_commerce_stores_table.php
Schema::create('commerce_stores', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->string('slug', 80);                       // public catalog slug, unique per org
    $t->string('name');
    $t->string('platform', 32);                   // magento|shopify|woocommerce|tradeflow|pos|custom|manual
    $t->string('base_url')->nullable();
    $t->string('default_currency', 3)->default('INR');
    $t->string('status', 24)->default('pending'); // pending|active|paused|error|disconnected
    $t->foreignUuid('legacy_connection_id')->nullable(); // soft ref to ecommerce_connections.id, NO FK
    $t->json('settings')->nullable();
    $t->timestamps();
    $t->softDeletes();
    $t->unique(['organization_id', 'slug']);
    $t->index(['organization_id', 'platform', 'status']);
});

// ..._000002_create_commerce_store_credentials_table.php   (secrets isolated from store row)
Schema::create('commerce_store_credentials', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->constrained('commerce_stores')->cascadeOnDelete();
    $t->string('credential_type', 32);            // api_key|oauth_token|basic|webhook_secret
    $t->text('payload_encrypted');                // Crypt::encryptString(json); model cast 'encrypted:array'
    $t->unsignedSmallInteger('key_version')->default(1);
    $t->string('fingerprint', 64)->nullable();    // sha256 of last 4 chars + type, for display only
    $t->timestamp('expires_at')->nullable();
    $t->timestamp('rotated_at')->nullable();
    $t->timestamp('last_verified_at')->nullable();
    $t->timestamps();
    $t->unique(['store_id', 'credential_type']);
    $t->index('organization_id');
});   // model: $hidden=['payload_encrypted']; never logged, never returned by API

// ..._000003_create_commerce_idempotency_keys_table.php
Schema::create('commerce_idempotency_keys', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->string('key', 120);
    $t->string('method', 8);
    $t->string('path', 255);
    $t->char('request_hash', 64);                 // sha256(body); mismatch on same key -> 422
    $t->unsignedSmallInteger('response_status')->nullable();
    $t->json('response_body')->nullable();
    $t->timestamp('locked_at')->nullable();       // in-flight guard
    $t->timestamp('expires_at');                  // 24h TTL, pruned by scheduled command
    $t->timestamps();
    $t->unique(['organization_id', 'key', 'method', 'path']);
    $t->index('expires_at');
});

// ..._000004_create_commerce_webhook_endpoints_table.php
Schema::create('commerce_webhook_endpoints', function (Blueprint $t) {   // inbound + outbound
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->nullable()->constrained('commerce_stores')->cascadeOnDelete();
    $t->string('direction', 8);                   // inbound|outbound
    $t->string('url')->nullable();                // outbound target (https only)
    $t->text('secret_encrypted');                 // HMAC secret
    $t->json('event_types');                      // e.g. ["catalog.product.updated"]
    $t->boolean('is_active')->default(true);
    $t->timestamp('secret_rotated_at')->nullable();
    $t->timestamps();
    $t->index(['organization_id', 'direction', 'is_active']);
});

// ..._000005_create_commerce_webhook_events_table.php   (ledger + replay protection)
Schema::create('commerce_webhook_events', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->nullable()->constrained('commerce_stores')->nullOnDelete();
    $t->foreignUuid('endpoint_id')->nullable()->constrained('commerce_webhook_endpoints')->nullOnDelete();
    $t->string('direction', 8);
    $t->string('provider', 32);
    $t->string('event_type', 80);
    $t->string('external_event_id', 160);          // provider event id or sha256(body) fallback
    $t->boolean('signature_valid');
    $t->string('status', 16)->default('received'); // received|processed|failed|dead|ignored
    $t->unsignedTinyInteger('attempts')->default(0);
    $t->json('payload')->nullable();               // PII-minimised; pruned at 30 days
    $t->text('error')->nullable();
    $t->timestamp('received_at');
    $t->timestamp('processed_at')->nullable();
    $t->timestamp('next_retry_at')->nullable();
    $t->timestamps();
    $t->unique(['organization_id', 'provider', 'external_event_id']); // dedupe
    $t->index(['organization_id', 'status', 'next_retry_at']);
});

// ..._000006_create_commerce_catalog_products_table.php
Schema::create('commerce_catalog_products', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->constrained('commerce_stores')->cascadeOnDelete();
    $t->string('external_id', 120)->nullable();
    $t->string('sku', 120)->nullable();
    $t->string('name');
    $t->longText('description')->nullable();
    $t->string('brand', 120)->nullable();
    $t->string('gtin', 14)->nullable();
    $t->string('category_path', 500)->nullable();
    $t->string('status', 16)->default('draft');    // draft|active|archived
    $t->boolean('agent_visible')->default(false);  // opt-in to agent catalog
    $t->json('images')->nullable();
    $t->json('ai_enrichment')->nullable();         // {source, model, confidence, reviewed_by, reviewed_at}
    $t->unsignedInteger('version')->default(1);    // optimistic concurrency / ETag
    $t->string('content_hash', 64)->nullable();
    $t->timestamp('last_synced_at')->nullable();
    $t->timestamps();
    $t->softDeletes();
    $t->unique(['store_id', 'external_id']);
    $t->unique(['organization_id', 'store_id', 'sku']);
    $t->index(['organization_id', 'status', 'agent_visible']);
    $t->fullText(['name', 'description']);
});

// ..._000007_create_commerce_catalog_variants_table.php
Schema::create('commerce_catalog_variants', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('product_id')->constrained('commerce_catalog_products')->cascadeOnDelete();
    $t->string('external_id', 120)->nullable();
    $t->string('sku', 120);
    $t->string('gtin', 14)->nullable();
    $t->json('option_values')->nullable();         // {"size":"M","color":"Red"}
    $t->integer('stock_quantity')->default(0);
    $t->string('availability', 24)->default('in_stock'); // in_stock|out_of_stock|preorder|backorder|discontinued
    $t->unsignedInteger('weight_grams')->nullable();
    $t->boolean('is_default')->default(false);
    $t->timestamps();
    $t->unique(['organization_id', 'sku']);
    $t->index(['product_id']);
});

// ..._000008_create_commerce_catalog_attributes_table.php  (EAV for typed, agent-readable facts)
Schema::create('commerce_catalog_attributes', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('product_id')->constrained('commerce_catalog_products')->cascadeOnDelete();
    $t->foreignUuid('variant_id')->nullable()->constrained('commerce_catalog_variants')->cascadeOnDelete();
    $t->string('code', 80);                        // schema.org-aligned where possible: color, material, size
    $t->string('label', 120)->nullable();
    $t->string('value_type', 12)->default('string'); // string|number|boolean|enum
    $t->string('value', 500);
    $t->string('unit', 16)->nullable();
    $t->timestamps();
    $t->index(['organization_id', 'code', 'value']);
    $t->index('product_id');
});

// ..._000009_create_commerce_catalog_offers_table.php
Schema::create('commerce_catalog_offers', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('variant_id')->constrained('commerce_catalog_variants')->cascadeOnDelete();
    $t->string('currency', 3);
    $t->unsignedBigInteger('price_minor');         // 49900 = INR 499.00
    $t->unsignedBigInteger('compare_at_minor')->nullable();
    $t->decimal('tax_rate', 5, 2)->nullable();     // GST %
    $t->boolean('price_includes_tax')->default(true);
    $t->string('price_list', 40)->default('retail'); // retail|b2b|<custom>
    $t->unsignedInteger('min_qty')->default(1);
    $t->timestamp('valid_from')->nullable();
    $t->timestamp('valid_through')->nullable();
    $t->string('condition', 16)->default('new');
    $t->timestamps();
    $t->index(['organization_id', 'variant_id', 'price_list']);
});

// ..._000010_create_commerce_sync_runs_table.php   (replaces simulated ecommerce_sync_logs for new flow)
Schema::create('commerce_sync_runs', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->constrained('commerce_stores')->cascadeOnDelete();
    $t->string('resource', 24);                    // products|inventory|orders|prices
    $t->string('direction', 8);                    // pull|push
    $t->string('trigger', 16);                     // manual|schedule|webhook
    $t->string('status', 16)->default('queued');   // queued|running|succeeded|partial|failed
    $t->unsignedInteger('items_seen')->default(0);
    $t->unsignedInteger('items_upserted')->default(0);
    $t->unsignedInteger('items_failed')->default(0);
    $t->string('cursor')->nullable();
    $t->string('error_code', 40)->nullable();
    $t->text('error_summary')->nullable();         // sanitised, no secrets
    $t->timestamp('started_at')->nullable();
    $t->timestamp('finished_at')->nullable();
    $t->timestamps();
    $t->index(['organization_id', 'store_id', 'status', 'created_at']);
});
// ..._000011_create_commerce_sync_errors_table.php: per-item failures
//   (id, organization_id, run_id FK, external_ref, error_code, message, payload_excerpt json, created_at; idx run_id)

// ..._000012_create_commerce_agent_feed_configs_table.php
Schema::create('commerce_agent_feed_configs', function (Blueprint $t) {
    $t->uuid('id')->primary();
    $t->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
    $t->foreignUuid('store_id')->constrained('commerce_stores')->cascadeOnDelete();
    $t->boolean('is_public')->default(false);      // default OFF (opt-in)
    $t->string('access_mode', 12)->default('public'); // public|token
    $t->char('token_hash', 64)->nullable();        // sha256 of feed token (token shown once)
    $t->json('include_fields')->nullable();       // allow-list; stock count hidden by default
    $t->boolean('expose_stock_quantity')->default(false);
    $t->boolean('expose_prices')->default(true);
    $t->json('mcp_tools_enabled')->nullable();     // ["search_products","get_product","check_availability"]
    $t->unsignedInteger('cache_ttl_seconds')->default(300);
    $t->unsignedInteger('rate_limit_per_min')->default(120);
    $t->timestamp('last_generated_at')->nullable();
    $t->string('etag', 64)->nullable();
    $t->timestamps();
    $t->unique('store_id');
});
```

Phase 2 (NOT in this phase): `commerce_orders` + `commerce_order_items` (replacing the legacy `ecommerce_orders`), `commerce_customers`, `commerce_inventory_ledger`, `commerce_invoices`, `commerce_carts`. Phase 1 order data is read through the legacy tables.

Rules: no migration may `Schema::table()` an existing table; `down()` drops only its own table. Reversibility and zero-downtime (create-only, no locks) are verified in `commerce-qa-security` CI against a copy of the schema.

---
## C. REST and Agentic Catalog contracts

### C.1 Common
- Base: `/api/v1/commerce`. JSON only. Versioning is by path.
- **Auth (merchant API):** the existing Sanctum bearer token (or session for the admin UI) is bound to `user.organization_id`. The org is ALWAYS taken from the token, never from the body or query. Each endpoint requires a permission: `commerce.stores.manage`, `commerce.catalog.read|write`, `commerce.sync.run`, `commerce.webhooks.manage`, `commerce.agent_feed.manage`. Middleware: `auth:sanctum`, `commerce.tenant` (sets org context and a global scope), `throttle:commerce-api` (default 120/min per org). Plus the existing `hasActiveProductCategory('ecommerce')` entitlement.
- **Auth (public feed):** none, or `Authorization: Bearer <feed token>` if `access_mode=token`. Resolved by `{orgSlug}` plus the store, never by an internal ID.
- **Idempotency:** all POST/PUT/PATCH/DELETE that create or mutate accept `Idempotency-Key` (8-120 chars; REQUIRED on `POST /stores/*/sync`, `POST /catalog/products`, `POST /webhooks/inbound/*`). Same key and same body replays the stored response with `Idempotent-Replayed: true`. Same key with a different body returns 422 `idempotency_key_reuse`. A request in flight returns 409 `idempotency_in_progress`. TTL is 24h.
- **Errors:** RFC 7807 `application/problem+json`: `{type, title, status, code, detail, request_id, errors?}`. Codes: 400 `bad_request`, 401 `unauthenticated`, 403 `forbidden`, 404 `not_found` (also returned for another tenant's resources, no 403 leak), 409 `conflict`, 412 `precondition_failed` (`If-Match` version), 422 `validation_failed`, 429 `rate_limited` (`Retry-After`), 5xx `server_error`.
- **Pagination:** cursor (`?cursor=&limit=1..100`) returns `{data:[], meta:{next_cursor}}`. IDs are UUIDs. Timestamps are ISO-8601 UTC. Money is `{currency, amount_minor}`.

### C.2 Endpoints (OpenAPI-style summary)

```yaml
openapi: 3.0.3
info: {title: Aprilo Commerce OS API, version: 1.0.0-phase1}
servers: [{url: /api/v1/commerce}]
security: [{sanctum: []}]
paths:
  /stores:
    get:  {summary: List stores, perm: commerce.stores.manage, responses: {200: StoreList}}
    post: {summary: Create store, headers: [Idempotency-Key],
           body: {name: string, slug: string, platform: enum, base_url: url?, default_currency: ISO4217},
           responses: {201: Store, 409: slug_taken, 422: validation_failed}}
  /stores/{storeId}:
    get: {200: Store, 404: not_found}
    patch: {headers: [If-Match], body: partial Store, 200: Store, 412: precondition_failed}
    delete: {204: soft-delete + revoke credentials}
  /stores/{storeId}/credentials:
    put:  {summary: Set or rotate credentials (write-only), body: {credential_type, payload: object},
           behaviour: encrypts, verifies against the platform, 200 {fingerprint, last_verified_at}, 422 credential_verification_failed}
           # NEVER returns the secret. GET returns only {credential_type, fingerprint, expires_at, rotated_at}
  /stores/{storeId}/sync:
    post: {headers: [Idempotency-Key required], body: {resource: products|inventory|orders|prices, mode: delta|full},
           responses: {202: SyncRun, 409: sync_already_running, 429}}
  /sync-runs:            {get: {filters: store_id, status, resource; 200: SyncRunList}}
  /sync-runs/{id}:       {get: {200: SyncRun + errors[] (paginated)}}
  /catalog/products:
    get:  {filters: store_id, status, q, sku, updated_since, agent_visible; 200: ProductList}
    post: {headers: [Idempotency-Key], body: Product{variants[],attributes[],offers[]}, 201: Product, 409: sku_conflict}
  /catalog/products/{id}:
    get: {200: Product (ETag: version)}
    patch: {headers: [If-Match], 200, 412}
    delete: {204 soft-delete}
  /catalog/products/{id}/enrich:
    post: {summary: AI enrichment (async), 202 {job_id}; result is stored as a draft in ai_enrichment, requires human approve before agent_visible}
  /catalog/imports:
    post: {multipart: file csv|xlsx|image, store_id; Idempotency-Key; 202 {import_id}}   # AI SKU importer (pim-catalog-engineer)
  /webhooks/endpoints:   {get, post: {url https-only, event_types[]; response includes the secret ONCE}}
  /webhooks/endpoints/{id}: {patch, delete}
  /webhooks/endpoints/{id}/rotate-secret: {post: 200 {secret (once), previous_valid_until: +24h}}
  /webhooks/events:      {get: filters status, provider; 200: list (no payload by default)}
  /webhooks/events/{id}/replay: {post: 202}
  /agent-feed/config:    {get, put: {is_public, access_mode, include_fields[], expose_stock_quantity, expose_prices, mcp_tools_enabled[], cache_ttl_seconds}}
  /agent-feed/token:     {post: 200 {token (once)}, delete: revoke}
  # Public, unauthenticated or feed-token:
  /{orgSlug}/agent-catalog.json:       {get: JSON-LD ItemList, see C.4}
  /{orgSlug}/agent-catalog/mcp:        {post: MCP JSON-RPC 2.0 (tools/list, tools/call), see C.5}
  # Inbound (provider to Aprilo), HMAC-verified, public route:
  /webhooks/inbound/{provider}/{endpointId}: {post: 200 {status:"accepted"|"duplicate"}, 401 invalid_signature}
```

### C.3 HMAC webhooks
- **Inbound** (`magento|shopify|woocommerce|tradeflow|pos`): provider-native scheme where one exists (Shopify `X-Shopify-Hmac-Sha256`, base64 HMAC-SHA256 of the RAW body with the app secret). For Magento, TradeFlow and POS use the Aprilo scheme below.
- **Aprilo scheme (inbound and outbound):**
  ```
  X-Aprilo-Timestamp: 1766300000          (unix seconds)
  X-Aprilo-Event-Id:  evt_<uuid>          (dedupe key)
  X-Aprilo-Signature: v1=<hex hmac_sha256(secret, timestamp + "." + raw_body)>
  ```
  Verify with `hash_equals`. Reject if |now - timestamp| > 300s (replay window). Verify the raw body BEFORE JSON parsing. On a valid signature, insert into `commerce_webhook_events` (unique `organization_id, provider, external_event_id`). A duplicate returns 200 `duplicate` with no side effects. Process asynchronously on the `commerce` queue with exponential backoff (1m, 5m, 30m, 2h, 12h, then `dead`). Respond within 3s. During rotation, accept both the current and previous secret for 24h.
- Invalid signature: 401, store a row with `signature_valid=false` (rate-limited), never process. Secrets are never logged.
- **Outbound events** (merchant subscriptions): `catalog.product.created|updated|deleted`, `sync.run.completed|failed`, `agent_feed.updated`. Body: `{id, type, created_at, organization_id, data}`, signed as above.

### C.4 Agentic Catalog: `GET /api/v1/commerce/{orgSlug}/agent-catalog.json`
- Query: `store` (optional slug), `cursor`, `limit` (<=100), `q`, `updated_since`. Headers: `ETag`/`If-None-Match` (304), `Cache-Control: public, max-age=<ttl>`. Returns only `status=active AND agent_visible=1`. Hides stock counts unless `expose_stock_quantity`. Never includes cost price, supplier, credentials or internal IDs (only `sku` and a public `@id`). Unknown or private feed returns 404 (not 403). Rate limited per IP and per org.
- `Content-Type: application/ld+json`.

```json
{
  "@context": ["https://schema.org", {"aprilo": "https://apriloinfotech.com/ns/commerce#"}],
  "@type": "ItemList",
  "@id": "https://api.apriloinfotech.com/api/v1/commerce/acme-grocers/agent-catalog.json",
  "name": "Acme Grocers catalog",
  "dateModified": "2026-12-21T19:00:00Z",
  "numberOfItems": 1,
  "aprilo:mcpEndpoint": "https://api.apriloinfotech.com/api/v1/commerce/acme-grocers/agent-catalog/mcp",
  "nextPage": null,
  "itemListElement": [{
    "@type": "ListItem", "position": 1,
    "item": {
      "@type": "Product",
      "@id": "https://api.apriloinfotech.com/api/v1/commerce/acme-grocers/products/ATTA-5KG",
      "sku": "ATTA-5KG", "gtin13": "8901234567890",
      "name": "Whole Wheat Atta 5kg", "description": "Stone-ground whole wheat flour.",
      "brand": {"@type": "Brand", "name": "Acme"},
      "category": "Grocery > Staples > Flour",
      "image": ["https://cdn.example.com/atta.jpg"],
      "additionalProperty": [{"@type": "PropertyValue", "name": "weight", "value": 5, "unitCode": "KGM"}],
      "offers": {
        "@type": "Offer", "priceCurrency": "INR", "price": "249.00",
        "priceValidUntil": "2027-03-31",
        "availability": "https://schema.org/InStock",
        "itemCondition": "https://schema.org/NewCondition",
        "url": "https://shop.acme.example/atta-5kg",
        "seller": {"@type": "Organization", "name": "Acme Grocers"},
        "eligibleQuantity": {"@type": "QuantitativeValue", "minValue": 1},
        "priceSpecification": {"@type": "UnitPriceSpecification", "valueAddedTaxIncluded": true}
      }
    }
  }]
}
```
Variants map to `ProductGroup` with `hasVariant[Product]` and `variesBy`. Multiple price lists map to multiple `Offer`s, with only public lists (`retail`) exposed. `availability` maps: in_stock=InStock, out_of_stock=OutOfStock, preorder=PreOrder, backorder=BackOrder, discontinued=Discontinued.

### C.5 MCP tool definitions: `POST .../agent-catalog/mcp` (JSON-RPC 2.0, read-only in Phase 1)
Methods: `initialize`, `tools/list`, `tools/call`. All tools are read-only. No cart, checkout or write tools in Phase 1.

```json
{"tools": [
 {"name": "search_products",
  "description": "Search the merchant catalog by text and filters. Returns schema.org Product summaries.",
  "inputSchema": {"type": "object", "properties": {
    "query": {"type": "string", "maxLength": 200},
    "category": {"type": "string"},
    "min_price": {"type": "number"}, "max_price": {"type": "number"},
    "in_stock_only": {"type": "boolean", "default": false},
    "limit": {"type": "integer", "minimum": 1, "maximum": 25, "default": 10},
    "cursor": {"type": "string"}}, "required": ["query"]}},
 {"name": "get_product",
  "description": "Get full details (variants, attributes, offers) for one product by SKU or id.",
  "inputSchema": {"type": "object", "properties": {"sku": {"type": "string"}, "id": {"type": "string"}}, "oneOf": [{"required": ["sku"]}, {"required": ["id"]}]}},
 {"name": "check_availability",
  "description": "Check availability and price for a SKU and quantity. Returns availability status; exact stock only if the merchant exposes it.",
  "inputSchema": {"type": "object", "properties": {"sku": {"type": "string"}, "quantity": {"type": "integer", "minimum": 1, "default": 1}, "price_list": {"type": "string", "default": "retail"}}, "required": ["sku"]}},
 {"name": "list_categories",
  "description": "List catalog categories.",
  "inputSchema": {"type": "object", "properties": {"parent": {"type": "string"}}}}
]}
```
`tools/call` results use `{content:[{type:"text", text:"<JSON-LD string>"}], isError:false}`. Errors use JSON-RPC codes -32602 (invalid params), -32001 (feed disabled), -32029 (rate limited). Tool output is limited to the same field allow-list as the JSON feed.

---
## D. Sprint 1 breakdown (2 weeks)

Write scope comes from the hierarchy skill: `app/Models/Commerce/*`, `app/Services/Commerce/*`, `app/Http/Controllers/Api/V1/Commerce/*`, `EcommerceAdminController`, `resources/js/commerce/*`, `tests/Feature/Commerce/*`, `docs/commerce-os/*`. To avoid concurrent edits, each engineer gets a subdirectory. Migrations live in `database/migrations/` as NEW files only. They are owned by the CTO and need the sign-offs in section E.

| Owner | Tasks | Own paths (exclusive) | Depends on |
|---|---|---|---|
| **aprilo-cto-architect** | Approve this doc, ADRs; sign-off requests S1-S4; add migrations `..._000001-000012` (new files only) after approval; `routes/commerce.php`; `commerce.tenant` middleware and `BelongsToOrganization` global-scope trait; Idempotency middleware; RFC7807 handler; OpenAPI file | `docs/commerce-os/architecture/*`, `docs/decisions/ADR/*`, `app/Services/Commerce/Core/*`, `app/Http/Middleware/Commerce/*`, `app/Models/Commerce/Concerns/*` | S1-S3 |
| **pim-catalog-engineer** | Models and repositories for catalog products/variants/attributes/offers; CRUD controllers `/catalog/*`; ETag/If-Match; AI SKU importer (CSV/XLSX via `DocumentParser`, draft-only enrichment via `GeminiAiProvider`); AgentFeed generator (JSON-LD builder, cache and ETag), MCP controller; `commerce_agent_feed_configs` endpoints | `app/Models/Commerce/Catalog/*`, `app/Services/Commerce/Catalog/*`, `app/Services/Commerce/AgentFeed/*`, `app/Http/Controllers/Api/V1/Commerce/Catalog*`, `.../AgentFeed*` | migrations, core middleware |
| **store-connector-engineer** | `ConnectorInterface` + Magento 2 and Shopify read connectors (products/inventory pull) with real API calls; `commerce_stores`/`credentials` CRUD and verify (encrypted); sync runs, queue jobs on `commerce` queue, cursor and retry; inbound webhook receiver and HMAC verifier, `commerce_webhook_events` ledger and replay; backfill command from legacy `ecommerce_connections` (read-only); TradeFlow/POS connector interface stubs and contract doc. Replace the fake sync in `EcommerceAdminController` with a call to the new service behind a feature flag. | `app/Models/Commerce/Store/*`, `app/Services/Commerce/Connectors/*`, `app/Services/Commerce/Webhooks/*`, `app/Jobs/Commerce/*`, `app/Http/Controllers/Api/V1/Commerce/{Store,Sync,Webhook}*`, `EcommerceAdminController` (only this file in Admin) | migrations, core |
| **whitelabel-app-factory** | Consume the agent-catalog and `/catalog` contracts. Phase 1 deliverable is a read-only storefront prototype (Next.js) and an app-config schema doc. No backend edits. | `resources/js/commerce/*`, `docs/commerce-os/apps/*` | OpenAPI file |
| **growth-crm-agent** | Design only in Sprint 1: WhatsApp commerce adapter spec that wraps `WhatsAppCloudApi::sendCustomText` (no edits to the shared service), Razorpay link use via `RazorpayPaymentLinkService` public API, and event list. Prototype `Services/Commerce/Growth/*` behind interface and fakes. Reuse-only. | `app/Services/Commerce/Growth/*`, `docs/commerce-os/growth/*` | none (spec-first) |
| **support-ops-engineer** | Sync-run and webhook-event diagnostics endpoints (read), runbooks, L1 "why did sync fail?" tool over `commerce_sync_runs/errors`, error-code catalog, onboarding checklist | `app/Services/Commerce/Support/*`, `app/Http/Controllers/Api/V1/Commerce/Diagnostics*`, `docs/commerce-os/support/*` | sync runs |
| **commerce-qa-security** | Test plan and feature tests: tenant isolation matrix (every endpoint x two orgs, expect 404), HMAC (bad signature, stale timestamp, replay, duplicate event), idempotency (replay, mismatch, concurrent), credential never exposed in API/logs/serialization, encrypted at rest (DB value != plaintext), feed opt-in/field allow-list, rate limits, migration up/down on a schema copy, sibling regression run (HR + chatbot suites) as a merge gate. Read-only on source. | `tests/Feature/Commerce/*`, `docs/commerce-os/qa/*` | all |

Definition of done for Sprint 1: all Phase 1 endpoints in C.2 are available except the Phase 2 items, QA gate is green, sibling suites show zero regressions, and the legacy admin screens work unchanged.

---
## E. Proposed touches to shared items (need sibling sign-off)

| # | Item | Change | Needs approval from |
|---|---|---|---|
| S1 | Shared `permissions` / `roles` data | Seeder inserts `commerce.*` permission rows (data only, no schema change) | `aprilo-group-ceo` (+ HR, Chatbot CEOs informed) |
| S2 | `routes/api.php` (shared file) | ONE added line to `require` `routes/commerce.php`, plus `RateLimiter::for('commerce-api')` in a Commerce-owned provider | `aprilo-group-ceo` |
| S3 | New DB FKs to `organizations(id)` and `users(id)` | Additive FK constraints from new `commerce_*` tables | `aprilo-group-ceo` |
| S4 | Queue/scheduler | New `commerce` queue and scheduled prune commands (new files; registration in the shared console routes or schedule file) | `aprilo-group-ceo` |
| S5 | `EcommerceAdminController` and legacy `ecommerce_*` tables | In-division. Replace the simulated sync behind a flag, add `encrypted` casts and `$hidden` to the legacy model (data migration to re-encrypt existing plaintext credentials is required first) | `aprilo-ecommerce-ceo` (in-division) |
| S6 | `WhatsAppCloudApi`, `Invoice`, Razorpay webhook | NONE proposed. Public methods only. If Phase 2 needs a payment-event hook, file a cross-department request. | n/a |

No change to `aprilo-hr` or `aprilo-chatbot` code, routes, tables or migrations is proposed.

## F. Open questions
1. Is the `v1/sales/commerce` Shopify/Magento flow to be retired in favour of Commerce OS connectors, or must both run in parallel?
2. Which credentials does `WhatsAppCloudApi` use today (platform or per-org)? Per-merchant WhatsApp numbers may need a new credential type (growth-crm-agent to confirm).
3. Where do TradeFlow and POS code live? They were not found in this repo.
4. Confirm that the Shopify webhook handler verifies HMAC (not in the audit's depth) and that `SalesChannel.inbound_webhook_key` is stored hashed or encrypted.
