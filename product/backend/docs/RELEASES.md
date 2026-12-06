# Aprilo Backend — Release Notes

## v2.0.0-alpha.4 — Sprint 6 (Workflow Automation Engine, Consultancy Analytics & Next.js Career Portal) — 2026-12-06

### Highlights
- **Idempotent Workflow Automation Engine:** Added `hr_workflow_definitions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, and `hr_automation_tasks` with condition matching, step-level audit logs, SLA task creation, and idempotency keys preventing duplicate executions (`/api/v1/hr/workflows/*`).
- **Consultancy & Recruitment Analytics API:** Added `GET /api/v1/hr/analytics/recruitment` reporting active clients, open vacancies, applications, stage funnel, interviews, offers, acceptance rate, placements, and AI call volume strictly scoped by `RecruitmentAccessService`.
- **Next.js Public Career Portal & Offer Acceptance UI (`e:\aprilo-infotech`):** Added `/careers` (`src/app/careers/page.tsx` + `src/components/hr/CareersPortalClient.tsx`) supporting static export, live vacancy search/filtering, consent-gated application + private resume upload, candidate status tracking, and tokenized offer accept/decline.

---

## v2.0.0-alpha.3 — Sprint 4 & 5 (Interviews, Scorecards, Offer Approvals & Public Career Portal) — 2026-12-06

### Highlights
- **Interview Management & Scorecards:** Added `hr_interviews`, `hr_interviewers`, and `hr_interview_feedback` with timezone-aware UTC scheduling, panel assignment, auto-transition to `interview_scheduled`, and structured interviewer scorecards (`/api/v1/hr/interviews/*`).
- **Offer Management & Mandatory Approval Gate:** Added `hr_offers` (`OFR-YYYY-NNNN`) and `hr_offer_approvals`. Enforces PRD v2.0 Section 4.8 — unapproved offers cannot be sent (`422`), only users with `hr.offers.approve` can authorize release, and sent offers generate a secure `acceptance_token` with expiry checks.
- **Public Career Portal & Candidate Self-Tracking (Rate-Limited):** Added `/api/v1/hr/public/careers/{orgSlug}`, `/apply` (consent + private resume upload + tracking token), `/applications/track/{trackingToken}` (zero internal notes/AI score leakage), and `/offers/{acceptanceToken}/respond`.

---

## v2.0.0-alpha.2 — Sprint 3 (Verifiable Onboarding & eKYC Pipeline + AI Resume Intelligence) — 2026-12-06

### Highlights
- **Zero Fake Checkboxes — Verifiable Onboarding & eKYC Pipeline:** Replaced naive checklist toggles with real backend verification gates (`OnboardingVerificationService`):
  - `hr_employee_verifications` supports PAN (`^[A-Z]{5}[0-9]{4}[A-Z]$`) and Aadhaar (`12 digits`, stored masked `XXXX-XXXX-1234` + SHA-256 hash — never plaintext), private document storage, and human HR reviewer sign-off with feedback/rejection reasons (pluggable for future UIDAI / NSDL APIs).
  - Enforced step gates (`kyc_pan_verified`, `kyc_aadhaar_verified`, `offer_letter_issued`, `id_card_active`, `human_evidence_required`) return `422` and log a `gate_blocked` event whenever a prerequisite is unsatisfied.
  - Added immutable `hr_onboarding_pipeline_logs` + `GET /api/v1/hr/onboarding/{checklist}/pipeline` reporting exact `current_stopped_at`, `blockers`, and chronological audit history.
- **AI Recruitment Intelligence & Per-Tenant Metering:**
  - Added `POST /api/v1/hr/jobs/generate-jd` (structured JD + screening questions requiring recruiter approval).
  - Added `POST /api/v1/hr/candidates/{candidate}/resume` (private `local` disk storage, text extraction, structured JSON profile with confidence & source excerpt) + `PATCH /api/v1/hr/candidates/{candidate}/parsed-profile` for recruiter review/correction.
  - Added `hr_ai_usage_logs` and `GET /api/v1/hr/ai/usage` for per-tenant AI call & token metering.

---

## v2.0.0-alpha.1 — Aprilo HR PRD v2.0 Sprint 2 (Multi-Client Consultancy & `/api/v1/hr` ATS Foundation) — 2026-12-06

### Highlights
- **Multi-Client Consultancy Data Model:** Added `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, and `hr_service_assignments` supporting Model B (Consultancy → Client Organizations → Scoped Recruiters → Client Portal) without mixing confidential data.
- **Candidate vs. Application Decoupling (Non-Breaking):** Upgraded `hr_candidates` into reusable org/consultancy person profiles with normalized email/phone duplicate detection + `hr_candidate_documents` + `hr_candidate_consents`, decoupled from job-specific `hr_applications`, immutable `hr_application_stage_history` (14-stage pipeline), and auditable `hr_candidate_screenings` (configurable 5-criteria weighted scoring).
- **Job Requisition Approvals & Revisions:** Upgraded `hr_job_postings` with `currency` (ISO), `approval_status`, `scoring_weights`, `custom_questions`, `revision_number`, and `Draft → Pending Approval → Published` workflow.
- **PRD v2.0 Roles & Multi-Dimensional Scoping:** Seeded `hr_recruiter`, `recruitment_manager`, `consultancy_admin`, `consultancy_recruiter`, `client_admin`, `client_hiring_manager` and 14 granular recruitment/consultancy permissions enforced via `RecruitmentAccessService`.
- **Versioned REST API (`/api/v1/hr/*`):** Added modular `ConsultancyController`, `JobController`, `CandidateController`, and `ApplicationController` under `app/Http/Controllers/Api/V1/Hr/`.

---

## v1.1.0 — Aprilo HR Operations Suite (Phase 2 & 3 + Vue 3 SPA) — 2026-12-06

### Highlights
- **Vue 3 Interactive HR Workspace (`/admin/hr`):** Upgraded the HR Operations Dashboard to a fast Vue 3 + Vite SPA (`resources/js/hr/HrApp.vue`) with zero-reload tab switching across Overview, Hiring ATS, Onboarding, Offboarding, Letters & Docs, Approvals, and People.
- **Hiring & Talent Acquisition (ATS):** Added `hr_job_postings` and `hr_candidates`, deterministic AI Fit Scoring (0–100% skill/experience match + summary), stage pipeline management, and **1-click Hire & Start Onboarding** conversion.
- **Automated Onboarding & Offboarding:** Added `hr_checklists`, `hr_checklist_items`, and `hr_resignations` with 6-step cross-team checklists (HR/IT/Manager/Finance), live progress tracking, FnF status management, and automatic ID card suspension on exit completion.
- **Official HR Letters & Printable PDF Engine:** Added `hr_document_templates` and `hr_issued_documents` with 4 pre-seeded corporate templates (Offer Letter, NOC, Salary Certificate, Experience & Relieving Letter), merge tokens, unique reference numbers (`LTR-YYYY-NNNN`), and print-ready letterhead view.
- **Realistic Corporate Demo Tenant (`Aprilo Infotech`):** Added `ApriloInfotechHrDemoSeeder` with 4 departments, 8 team members across Owner, HR Manager, Engineering Manager, Developers, QA, Onboarding New Joiner, and Exiting Staff, plus live leaves, WFH, special requests, checklists, issued letter, and ATS candidates.
- **Agent Skill & Architecture Docs:** Added `.agents/skills/aprilo-hr-operations/SKILL.md` and `docs/HR_OPERATIONS_ARCHITECTURE.md`.

---

## v1.0.0 — Aprilo HR Operations Foundation (Phase 1) — 2026-12-06

### Highlights
- **Strict HR Role & Navigation Isolation:** Removed Live Chatbox, E-Commerce, Widget AI, and Embed Script clutter from HR Admin navigation and dashboard. Fixed `authorizeAdmin()` 403 bug for HR-only `owner` accounts and added granular `permission:*` middleware across all HR routes.
- **Core HR Schema:** Added `hr_departments`, `hr_employee_profiles`, `hr_leave_types` (India-first defaults: CL/SL/EL/LOP), `hr_leave_balances`, and `hr_special_requests`.
- **Policy-Driven Leave Accounting:** Automatic leave balance deduction on approval and refund on status reversal via `HrOperationsService`.
- **Employee Self-Service Portal (`/admin/ess`):** Added dedicated employee portal for viewing leave balances, digital ID cards, and submitting Leave, WFH, and Special HR Requests.
- **New System Role:** Added `dept_manager` (Department Manager) with direct-report scoping and confidential request protection.
