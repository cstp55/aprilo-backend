# Sprint 1 governance addendum (aprilo-group-ceo)

Status: binding on all `aprilo-ecommerce` agents for Sprint 1. Source: impact memos from `aprilo-hr-ceo` and `aprilo-chatbot-ceo` on `CTO_AUDIT_AND_PHASE1_CONTRACTS.md`.

## 1. Scope decisions

| Item | Decision |
| :--- | :--- |
| Plan/Subscription usage-billing hook (WhatsApp, AI credits, GMV) | **Deferred out of Sprint 1.** Needs a filed Cross-Department Request. Nothing in Sprint 1 touches `plans`, `subscriptions`, `invoices`, `products`, `organization_chat_usages`. |
| AI credits | Future Commerce-owned ledger (`commerce_ai_credit_ledger`, `commerce_usage_events`, `commerce_usage_balances`). Meter only AI calls Commerce itself starts. Sprint 1 builds none of it beyond schema design. |
| Shared WhatsApp number (`WhatsAppCloudApi`) | Sprint 1 sends nothing in bulk. Customer-initiated transactional replies only, hard per-org and global caps, no campaigns or cart recovery. Per-org WhatsApp client is a Phase 2 Commerce-owned class. |
| Package 1 Starter vs `store-growth` | Sit beside it. Do not mutate or re-slug existing plan rows. New plan slugs use prefixes `ecom-`, `trade-`, `shop-`, `dine-`, seeded insert-only, and not in Sprint 1. |
| `v1/sales/commerce/*` flow | Keep running in parallel. No retirement without a migration ADR. |
| Gemini use | Batch enrichment runs on the `commerce` queue with rate limiting and back-off, never synchronous on web workers. Separate Gemini key or per-tenant cap before any bulk run. |

## 2. Binding conditions (S1 to S5)

**S1 permissions.** New Commerce-owned seeder, category `commerce`, slugs unique and never `hr.*`, `employee.*` or existing `ecommerce.*`. Idempotent (`firstOrCreate`). Role attach uses `syncWithoutDetaching` only. No edits to `RolesAndPermissionsSeeder`. No grants to existing support or chatbot roles.

**S2 routes.** One appended `require` line at the end of `routes/api.php`. Prefix exactly `v1/commerce` (public catalog routes literal-prefixed). No fallback, no global `Route::bind` or `pattern`. Limiter `commerce-api` registered in a new Commerce provider listed in `bootstrap/providers.php`. No edits to `AppServiceProvider`, `bootstrap/app.php` middleware, or `routes/web.php`. Tenant middleware and global scope apply to Commerce models and routes only. Agent-catalog throttle is per-IP and separate from widget limits.

**S3 schema.** New tables only. No `Schema::table()` on shared tables. `down()` drops only its own table. Filenames `2026_12_22_*` or later. UUID types match `organizations.id` and `users.id`. Any `users` FK is `nullOnDelete`. Table names must not collide with existing `commerce*` or `ecommerce*` tables. Verify org-delete cascade on a schema copy with HR data.

**S4 queue and schedule.** Every Commerce job calls `onQueue('commerce')`. A dedicated `queue:work --queue=commerce` worker. The `default` worker is not changed. Redis or a separate queue connection before go-live. Bounded tries, timeout and backoff, dead status. Never `queue:flush` or `queue:retry all`. Schedules live in a Commerce provider or an appended console file, `withoutOverlapping` and `onOneServer`, chunked prunes, off-peak.

**S5 legacy ecommerce.** `/api/ecommerce/license/validate` unchanged. Credential re-encryption is a Commerce-owned, reversible, data-only command, tested against a backup. Real sync sits behind a flag. No changes to `Organization` or `User` models.

**S6 shared services.** No changes to `WhatsAppCloudApi`, `Invoice`, the Razorpay webhook, `webhooks/support/*`, or sales WhatsApp webhooks. No Commerce listeners on them.

## 3. Cross-Department Requests to file (not Sprint 1 work)
1. To `aprilo-chatbot-ceo`: versioned read-only usage contract (tokens per org per period) and L1/L2 AI support and AI shopping assistant access.
2. To `aprilo-group-ceo`: billing and entitlement contract for usage add-ons.

## 4. QA gate (`commerce-qa-security`), required before merge
- Full HR PHPUnit suite, plus seeder idempotency test: re-run `RolesAndPermissionsSeeder`, then the Commerce seeder, and compare every HR role's permission slug set to a snapshot.
- Widget, live chat, support and queue regression suites green.
- Grep that no chatbot or support code reads `ecommerce_*` tables.
- Run `ProductsAndPlansSeeder` against an HR-seeded DB and diff HR plans.
- Route collision test for `/widget/*`, `/webhooks/*`, `/portals/*`, `v1/hr/*`, `v1/sales/*`.
- Tenant isolation, webhook HMAC and replay, idempotency tests for all new endpoints.

## 5. Sign-offs and added gate items

- `aprilo-hr-ceo`: ZERO IMPACT CONFIRMED (Sprint 1, gated by section 4).
- `aprilo-chatbot-ceo`: ZERO IMPACT CONFIRMED (Sprint 1, gated by section 4).
- Both lapse if Sprint 1 touches shared tables, the `default` queue worker or shared providers, or if any gate item is red.

Added gate items:
1. HR permission snapshot across the sequence `RolesAndPermissionsSeeder`, Commerce seeder, `RolesAndPermissionsSeeder`. Every HR role identical. `owner` and `super_admin` differ only by `commerce.*` rows.
2. Route collision test also covers `webhooks/razorpay` and `webhooks/support/*`, and confirms no `v1/hr/*` middleware stack changes.
3. WhatsApp per-org and global send caps and the Gemini per-tenant cap are numeric config values with tests. The global WhatsApp cap leaves headroom for support.
4. Regression suites include `WidgetChatController` (`/widget/*`), `SalesWebhookController` (`/v1/sales/widget/messages`, WhatsApp webhooks), `SupportAiDraftService` and `WhatsAppSupportChannelAdapter`.
5. No Gemini calls from Commerce in shared or staging environments beyond single-item test calls until a separate key exists.
