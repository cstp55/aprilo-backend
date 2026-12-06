# Aprilo HR — PRD v2.0 Reconciliation, Gap Report & Upgrade Plan (Sprint 1 Deliverable)

**Date:** 2026-12-06  
**Authoritative Spec:** `docs/PRD_v2.md`  
**Repository Audited:** `E:\aprilo\product\backend` (+ Next.js frontend in `e:\aprilo-infotech`)

---

## 1. Executive Summary: Where We Stand Against PRD v2.0

PRD v2.0 upgrades Aprilo HR from a single-tenant HRMS into a **dual-model SaaS platform** (Model A: Direct Company + Model B: Multi-Client HR Consultancy) with **Recruitment & ATS + AI Resume Intelligence** as the P0 flagship release, backed by versioned `/api/v1/hr` REST APIs and Next.js + TypeScript portals.

Good news: **Release 0 (Existing System Stabilization)** is complete, and **Sprint 2 & Sprint 3** are now implemented with **real workflow-backed verification gates** (no bare checkboxes — onboarding enforces PAN/Aadhaar eKYC format validation + human HR sign-off / future UIDAI adapter, real offer-letter & ID-card checks, mandatory evidence notes, and an immutable `hr_onboarding_pipeline_logs` audit trail showing exactly where onboarding is stopped and why it is pending).

---

## 2. Current Implementation vs. PRD v2.0 Gap Matrix

| PRD v2.0 Area | Already Implemented in `E:\aprilo\product\backend` | Gap / Upgrade Needed for PRD v2.0 |
| :--- | :--- | :--- |
| **Release 0: Stabilization & RBAC** | `hr_admin` / `dept_manager` / `employee` isolation fixed; `authorizeAdmin()` bug fixed; `permission:*` middleware enforced on HR routes; 15/15 regression tests passing | Add new PRD v2.0 roles (`hr_recruiter`, `recruitment_manager`, `consultancy_admin`, `consultancy_recruiter`, `client_admin`, `client_hiring_manager`) + scoped Laravel Policies (Org + Client + Assigned Job) |
| **Multi-Client Consultancy (P0)** | Multi-tenant `organizations` table exists | **Missing:** `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`, client-scoped access policies & consultancy dashboard |
| **Job Requisitions & AI JD (P0)** | Basic `hr_job_postings` table + CRUD in `HrWorkspaceApiController` | **Upgrade:** Add `hr_job_requisitions`, `hr_job_skills`, approval workflow (`Draft → Pending Approval → Approved → Published → On Hold → Closed`), currency (`ISO`), hiring manager/recruiter assignments, revision tracking, and **AI JD Generator** via `AiAnswerService` / `GeminiAiProvider` |
| **Candidates vs. Applications Split (P0)** | `hr_candidates` currently embeds `job_posting_id` and `stage` directly (1:1) | **Critical Schema Upgrade:** Decouple `hr_candidates` (reusable person profile with duplicate detection + `hr_candidate_documents` + `hr_candidate_consents`) from `hr_applications` (job-specific lifecycle + `hr_application_stage_history` + `hr_candidate_screenings`) |
| **AI Resume Parser & Configurable Matching (P0)** | Deterministic keyword scorer in `HrAutomationService::scoreCandidateFit()`; `DocumentParser.php` + `GeminiAiProvider.php` already exist in platform | **Upgrade:** Private storage upload (PDF/DOCX/DOC), queued `ParseCandidateResumeJob` using `DocumentParser` + LLM structured JSON extraction with confidence & source refs, configurable 5-criteria weights per job (35/25/20/10/10), prompt/model version audit trail, per-tenant AI usage logging |
| **Interviews & Scorecards (P0)** | `interview_at` / `interviewer_id` columns on `hr_candidates` | **Missing:** `hr_interviews`, `hr_interviewers`, `hr_interview_feedback` (timezone-aware rounds, scorecards, reschedule/cancel, email/WhatsApp invites) |
| **Offer Management (P0/P1)** | `hr_document_templates` & `hr_issued_documents` with merge tokens + printable PDF view | **Upgrade:** `hr_offers` & `hr_offer_approvals` (compensation breakdown, currency, expiry, mandatory approver sign-off, secure tokenized candidate acceptance link) |
| **Workflow Automation Engine (P0)** | Laravel Queues + `AuditLogger` + `WhatsAppCloudApi` + `TeamsIntegrationService` exist | **Missing:** `hr_workflow_definitions`, `hr_workflow_versions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, `hr_automation_tasks`, `hr_notification_logs` with idempotency, retry, and SLA controls |
| **Versioned API (`/api/v1/hr`)** | Session-auth `/admin/hr/api/*` endpoints for internal Blade/Vue console | **Upgrade:** Dedicated Sanctum/token + session versioned `/api/v1/hr/*` REST controllers & Laravel API Resources (`Jobs`, `Candidates`, `Applications`, `Interviews`, `Offers`, `Consultancies`, `Workflows`) + rate-limited public career endpoints |
| **Frontend Architecture** | Blade Admin Console + Vue 3 SPA at `/admin/hr` (fast internal ops) | **Align with PRD v2.0:** Keep Blade for Admin/Config; build **Next.js + TypeScript** apps (in `e:\aprilo-infotech` or dedicated HR frontend) for Recruitment Workspace, Consultancy Portal, Client Portal, Public Career Pages (`/careers/[slug]`), and ESS consuming `/api/v1/hr` |
| **Core HR, Leaves, ESS, Checklists (P1/P2)** | **Already Built:** Departments, Employee Profiles, Leave Types/Balances, Special Requests, Onboarding/Offboarding Checklists, Resignations, ID Cards, ESS Portal | Ready to expose over `/api/v1/hr/*` and enhance later in Release 3–5 (Attendance, Payroll prep, Localization packs) |

---

## 3. Recommended Migration Reconciliation Strategy (Zero Breaking Changes)

Because `hr_job_postings` and `hr_candidates` already exist from our earlier migration (`2026_12_06_000002`), Sprint 2 should use **additive, non-breaking migrations**:
1. **Migration `create_hr_consultancy_tables`:** `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`.
2. **Migration `upgrade_hr_recruitment_v2_tables`:**
   - Extend `hr_job_postings` with `currency`, `hiring_manager_id`, `approval_status`, `scoring_weights` (json), `custom_questions` (json), `published_at`.
   - Make `hr_candidates.job_posting_id` nullable (so candidates exist independently per org/consultancy), add `normalized_email`, `normalized_phone`, `location`, `notice_period_days`, `current_ctc`, `source`, `parsed_profile_json`.
   - Create `hr_candidate_documents`, `hr_candidate_consents`, `hr_applications`, `hr_application_stage_history`, `hr_candidate_screenings`.
   - Backfill existing `hr_candidates` rows into `hr_applications` so `ApriloInfotechHrDemoSeeder` and existing tests remain 100% intact.
3. **Migration `create_hr_interviews_and_offers_tables`:** `hr_interviews`, `hr_interviewers`, `hr_interview_feedback`, `hr_offers`, `hr_offer_approvals`.
4. **Migration `create_hr_workflow_engine_tables`:** `hr_workflow_definitions`, `hr_workflow_versions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, `hr_automation_tasks`, `hr_notification_logs`.

---

## 4. Technical Backlog: Immediate Next Sprints

### Sprint 2 — Recruitment Foundation & `/api/v1/hr` APIs (Ready to Start)
- [ ] Run Consultancy + Recruitment v2 migrations (non-breaking backfill for existing candidates).
- [ ] Seed new PRD v2.0 roles & granular permissions (`hr.jobs.*`, `hr.candidates.*`, `hr.screening.*`, `hr.interviews.*`, `hr.offers.*`, `hr.clients.*`).
- [ ] Implement Laravel Policies enforcing multi-dimensional authorization (Org + Consultancy-Client + Assigned Recruiter/Job).
- [ ] Build `/api/v1/hr/jobs`, `/api/v1/hr/candidates`, `/api/v1/hr/applications` controllers + FormRequests + JSON Resources + Feature Tests.

### Sprint 3 — AI Resume Intelligence (Queued)
- [ ] Private disk resume upload (PDF/DOCX/DOC) with MIME/size validation.
- [ ] `ParseCandidateResumeJob` reusing `DocumentParser` + `GeminiAiProvider` with strict JSON schema validation, confidence scores, and retry/dead-letter handling.
- [ ] `ScreenApplicationJob` implementing configurable 5-criteria weighted scoring, explainable JSON output, prompt/model version logging, and per-tenant AI usage metering.
- [ ] `POST /api/v1/hr/jobs/generate-jd` AI JD Generator endpoint.

### Sprint 4 & 5 — Pipeline, Interviews, Offers & Public Career Portal
- [ ] 14-stage customizable pipeline + immutable `hr_application_stage_history`.
- [ ] Timezone-aware Interview scheduling, interviewer assignment, scorecards & notifications.
- [ ] Offer approval workflow + secure tokenized candidate acceptance page.
- [ ] Public Career Portal (`/careers/{slug}`) in Next.js + TypeScript consuming public rate-limited `/api/v1/hr/public/careers/{slug}` endpoints.

### Sprint 6 — Multi-Client Consultancy & Client Portal
- [ ] Consultancy Workspace & Client Portal scoped strictly by `hr_consultancy_clients` + `hr_service_assignments`.
- [ ] Cross-tenant security & isolation test suite verifying zero data leakage between clients.
