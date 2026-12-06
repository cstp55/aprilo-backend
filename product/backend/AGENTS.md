# Aprilo HR — Engineering Constitution

## 1. Product Context

Aprilo HR is a multi-tenant, AI-powered HR operations and recruitment automation SaaS platform built inside the unified Aprilo backend (`E:\aprilo\product\backend`).

Target customers:
- **Model A — Direct Businesses:** Startups, SMEs, and growing enterprises managing their own HR & recruitment.
- **Model B — HR Consultancies & Recruitment Agencies:** Multi-client workspaces managing multiple client organizations without mixing confidential data.

Initial market: India (global-ready: UTC timestamps, ISO currencies, configurable localization).
First flagship milestone: Recruitment & Applicant Tracking System (ATS) + AI Resume Intelligence + Verifiable Onboarding/eKYC.
Authoritative specification: `docs/PRD_v2.md` and `docs/PRD_v2_RECONCILIATION_AND_BACKLOG.md`.

## 2. Verified Runtime & Platform Facts

- **Backend:** Laravel Framework `13.19.0`, PHP `8.5.8`, MySQL primary database (`aprilo` dev / `aprilo_test` testing), Laravel Sanctum `^4.3` (API tokens) + Laravel Web Session Auth (Admin Console).
- **Testing & Formatting:** PHPUnit `^12.5.12` (`php artisan test`), Laravel Pint `^1.27` (`./vendor/bin/pint`).
- **Internal Admin Frontend:** Laravel Blade + Vite `8.4.1` + Vue `3` + Tailwind CSS `v4` (`resources/js/hr/HrApp.vue`, `npm run build`).
- **External Portals Frontend:** Next.js `16.3.5` + React `19.2.8` + TypeScript `5` (`e:\aprilo-infotech`) consuming versioned `/api/v1/hr/*` REST APIs.
- **Shared Platform Services (REUSE, DO NOT DUPLICATE):** `Organization`, `User`, `Role`, `Permission`, `CheckPermission`, `Product`, `Plan`, `Subscription`, Razorpay billing, `GeminiAiProvider`/`LocalAiProvider`, `DocumentParser` (`smalot/pdfparser`), `WhatsAppCloudApi`, `TeamsIntegrationService`, `AuditLogger`, Dynamic Form Builder, and Support SLA engine.

## 3. Existing System Is the Source of Truth

This is an existing multi-product SaaS codebase, not a greenfield project.

Before changing anything:
1. Inspect the existing implementation.
2. Identify reusable services, models, migrations, routes, and components.
3. Trace the existing request, authentication, and authorization flow.
4. Identify dependencies and regression risks across sibling products (`aprilo-ai`, `aprilo-chatbot`, `aprilo-support`, `aprilo-ecommerce`).
5. Propose the smallest safe change.

Never assume a feature is missing simply because it is not documented. Never replace an existing implementation without proving why replacement is necessary.

## 4. Architecture Constraints

- Laravel remains the backend and system of record.
- MySQL remains the primary relational database.
- Existing Blade admin functionality must be preserved.
- Next.js + TypeScript is used for external portals (Recruitment Workspace, Consultancy Portal, Client Portal, Public Career Pages, Employee Self-Service).
- All new APIs MUST be versioned under `/api/v1/hr/*`.
- Keep business logic in `app/Services/Hr/*`, queued jobs in `app/Jobs/Hr/*`, and authorization in `RecruitmentAccessService` / Policies — NEVER bloat `AdminConsoleController`.
- Onboarding/offboarding steps MUST enforce real backend verification gates (`OnboardingVerificationService`) — never rely on bare UI checkboxes without verified evidence or eKYC review.

## 5. Multi-Tenant & Consultancy Security

- Every tenant-owned record MUST be scoped to an authorized `organization_id`.
- Never trust `organization_id` supplied by the browser without server-side authorization (`RecruitmentAccessService::canAccessOrganization()`).
- Never expose one consultancy's or client's data to another tenant or unassigned recruiter.
- Client Portal roles (`client_admin`, `client_hiring_manager`) may ONLY view applications where `submitted_to_client = true`.
- `hr_admin` MUST NEVER receive `chatbot`, `widget.*`, `live_chat.*`, or `ecommerce.*` permissions.
- Enforce authorization on the backend (`permission:*` middleware + service/policy checks), never only in the UI.
- Mask & hash sensitive KYC identifiers (PAN, Aadhaar) — NEVER store raw 12-digit Aadhaar in plaintext; store all resumes and KYC proofs in private storage (`private/hr/...`), never `public/`.

## 6. Database Safety

Before creating or changing a migration:
1. Inspect existing migrations and schema in `database/migrations/`.
2. Check for duplicate concepts and reusable tables.
3. Keep migrations additive and non-breaking for existing production records.
4. Define clean `down()` rollback behavior.
5. Never run migrations against production without explicit human approval.

## 7. AI Governance

- All AI outputs must be validated against structured JSON schemas.
- Record `model_name`, `prompt_version`, and per-tenant usage in `hr_ai_usage_logs`.
- Never retrieve data across tenant boundaries.
- AI is decision support only — NEVER auto-reject candidates based solely on AI score, and NEVER score on protected personal characteristics.
- Human review and override tracking are mandatory for consequential recruitment decisions.

## 8. Development Process & Non-Negotiable Rules

For every feature:
1. Understand the user story and PRD section.
2. Inspect relevant existing code.
3. Write a file-by-file implementation plan before editing.
4. Implement the smallest complete change within your agent role's write boundary.
5. Add tests covering success, validation, RBAC authorization, and cross-tenant isolation.
6. Run targeted and regression tests (`php artisan test --filter=...`).
7. Report changed files, DB/API changes, actual test results, security considerations, and known limitations.

Non-negotiable:
- Do not delete existing functionality without approval.
- Do not invent database columns, APIs, or services that do not exist.
- Do not silently break `/api/v1/hr/*` contracts or sibling Aprilo SaaS products.
- Do not commit secrets or `.env` files.
- Do not suppress failing tests or claim tests passed unless actually executed.
- Do not deploy or modify production infrastructure without explicit human approval.
