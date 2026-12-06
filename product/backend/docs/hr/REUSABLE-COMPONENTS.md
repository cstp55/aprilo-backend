# Aprilo HR v3.0 — Reusable Platform Components

Before building new HR v3.0 capabilities, the following verified Aprilo SaaS components are reused directly without duplication.

## 1. Authentication, Multi-Tenancy & RBAC (Laravel)
- `App\Models\Organization`, `App\Models\OrganizationSetting`, `App\Models\OrganizationEntitlement`: Canonical tenant boundary (`organization_id`) and product entitlements (`aprilo-hr`, `aprilo-ai`, `aprilo-support`, `aprilo-ecommerce`).
- `App\Models\User`, `App\Models\Role`, `App\Models\Permission`, `App\Http\Middleware\CheckPermission`: Existing Sanctum + session auth and granular permission enforcement (`permission:hr.jobs.view`, etc.).
- `App\Services\Audit\AuditLogger` & `App\Models\AuditEvent`: Reusable immutable audit trail for high-risk actions.
- `App\Services\RazorpaySubscriptionService` & `App\Models\Subscription` / `Plan`: Existing billing & subscription management.

## 2. AI & Document Processing Infrastructure
- `App\Services\AI\AiProviderInterface`, `GeminiAiProvider`, `LocalAiProvider`: Existing AI provider abstraction. HR agents reuse organization-level `gemini_api_key` and `gemini_model` from `OrganizationSetting` when configured, with deterministic schema-validated fallback.
- `App\Services\Knowledge\DocumentParser`, `ChunkingService`, `EmbeddingService`, `RetrievalService`: Existing PDF/DOCX/text parsing and RAG pipeline (reusable for HR policy Q&A and resume text extraction).
- `App\Models\HrAiUsageLog`: Existing per-tenant AI usage and latency ledger.

## 3. Communication Channels
- `App\Services\WhatsAppCloudApi`: Existing Meta WhatsApp Cloud API integration (reusable in Phase 2 for approved candidate outreach).
- `App\Services\Teams\TeamsIntegrationService`: Existing Microsoft Teams webhook/bot integration (reusable for hiring manager approval notifications).
- `App\Services\Support\Channels\EmailSupportChannelAdapter`: Existing email channel pattern.

## 4. Existing HR v1/v2 Domain Services (Retained & Extended)
- `App\Services\Hr\HrOperationsService`: Employee directory, departments, leave balances, WFH, special requests.
- `App\Services\Hr\OnboardingVerificationService`: Real backend verification gates + masked/hashed PAN/Aadhaar eKYC + pipeline blocker logs.
- `App\Services\Hr\RecruitmentAccessService`: Multi-client consultancy tenant + assignment scoping.
- `App\Services\Hr\RecruitmentPipelineService`: 14-stage application pipeline + audit history + 5-criteria screening.
- `App\Services\Hr\InterviewService` & `OfferService`: Interviews, panel scorecards, mandatory offer approval workflow, tokenized candidate acceptance.
- `App\Services\Hr\WorkflowAutomationService`: Event-driven workflow definitions, execution tracking, and automation task queue.

## 5. Frontend Assets
- **Internal HR Console (`E:\aprilo\product\backend\resources\js\hr\HrApp.vue`):** Vue 3 + Tailwind v4 SPA mounted inside `/admin/hr` with existing session auth and CSRF handling.
- **Next.js Public Portals (`e:\aprilo-infotech`):** Existing Tailwind design tokens, `CareersPortalClient.tsx`, and `DynamicTicketForm.tsx` (reusable pattern for dynamic candidate/HR forms).
