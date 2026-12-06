# Aprilo HR v3.0 — Repository Implementation Audit

**Audit Date:** 2026-12-06  
**Repositories Audited:**
- Backend & Internal Admin Console: `E:\aprilo\product\backend` (Laravel 13.19.0, PHP 8.5.8, MySQL, Sanctum ^4.3, Vite 8.4 + Vue 3 + Tailwind v4, PHPUnit 12.5)
- Frontend / Marketing & Public Portals: `e:\aprilo-infotech` (Next.js 16.3.5, React 19, TypeScript, Tailwind CSS)

**Status Classification Rules:**
- **Implemented and verified:** Exists in code, backed by real persistence/logic, and covered by passing automated tests.
- **Partially implemented:** Core structure exists, but key PRD v3.0 requirements (e.g., live AI gateway schema validation, separate requirement state machine, async queue execution, or full UI) are missing.
- **Prototype only:** Simulated, deterministic stub, or UI placeholder without real external integration or end-to-end persistence.
- **Not implemented:** Does not exist yet.
- **Requires verification:** Exists in shared platform code, not yet verified specifically for HR flows.

---

## 1. Capability Audit Matrix

| Domain / Capability | Status | Evidence & Honest Assessment |
|---|---|---|
| **Multi-Tenant Organization & Auth (Sanctum + Session)** | Implemented and verified | `Organization`, `User`, `Role`, `Permission`, `CheckPermission` middleware, `OrganizationEntitlement`. Verified across 21/21 PHPUnit tests. |
| **HR RBAC & Clean Separation from Ecommerce/Chatbot** | Implemented and verified | `RolesAndPermissionsSeeder` separates `hr_admin`, `dept_manager`, `hr_recruiter`, `recruitment_manager`, `consultancy_admin`, `consultancy_recruiter`, `client_admin`, `client_hiring_manager`. Verified in `RolesAndPermissionsTest`. |
| **Core HR Operations (Directory, Depts, Leave, WFH, Special Requests, Resignations)** | Implemented and verified | `HrOperationsService`, `HrDepartment`, `HrEmployeeProfile`, `HrLeaveType`, `HrLeaveBalance`, `LeaveRequest`, `WfhRequest`, `HrSpecialRequest`, `HrResignation`. Verified in `HrOperationsPhaseOneTest` & `HrOperationsPhaseTwoAndThreeTest`. |
| **Verifiable Onboarding Pipeline & eKYC (PAN/Aadhaar Masked+Hashed)** | Implemented and verified | `OnboardingVerificationService`, `HrEmployeeVerification`, `HrOnboardingPipelineLog`, `HrChecklistItem` real gate columns (no bare checkboxes). Live UIDAI/NSDL API integration is **Not implemented** (human reviewer approval gate is implemented). |
| **Multi-Client HR Consultancy & Recruiter Assignments** | Implemented and verified | `HrConsultancy`, `HrConsultancyClient`, `HrClientContact`, `HrServiceAssignment`, `RecruitmentAccessService`, `/api/v1/hr/consultancies/*`. Verified in `HrV2SprintTwoTest`. |
| **Job Requisitions & 14-Stage ATS Application Pipeline** | Implemented and verified | `HrJobPosting`, `HrCandidate`, `HrApplication`, `HrApplicationStageHistory`, `HrCandidateScreening`, `RecruitmentPipelineService`. Verified in `HrV2SprintTwoTest`. |
| **Interviews, Scorecards & Offer Approval Workflow** | Implemented and verified | `InterviewService`, `OfferService`, `HrInterview`, `HrInterviewFeedback`, `HrOffer`, `HrOfferApproval`, tokenized candidate offer response. Verified in `HrV2SprintFourAndFiveTest`. |
| **Document Templates, Offer Letter Print Themes & ID Cards** | Partially implemented | `HrDocumentTemplate`, `HrIssuedDocument`, `IdCard`, `print-offer.blade.php` (3 themes), `print-document.blade.php`. Print/HTML-to-PDF exists; **Visual Document Studio** (drag-and-drop canvas designer + server-side PDF renderer like DomPDF/Chromium) is **Not implemented**. |
| **Public Career Portal & Tokenized Offer View (Next.js)** | Implemented and verified | `PublicCareerPortalController` (`/api/v1/hr/public/*`, rate-limited) + `e:\aprilo-infotech\src\app\careers\page.tsx` + `CareersPortalClient.tsx`. |
| **Workflow Automation Engine (Backend Execution)** | Implemented and verified | `WorkflowAutomationService`, `HrWorkflowDefinition`, `HrWorkflowExecution`, `HrWorkflowExecutionStep`, `HrAutomationTask`. Verified in `HrV2SprintSixTest`. **Visual Node/Flowchart Editor UI** is **Not implemented**. |
| **Conversational Hiring Requirement Builder & Separate Requirement State Machine** | **Not implemented** | `HrJobPosting` currently combines requisition + posting. No `hr_hiring_requirements`, `hr_requirement_skills`, clarifying questions engine, or Draft -> Clarification -> Approval -> Sourcing -> Review state machine yet. **(Target of Vertical Slice 1)** |
| **Provider-Independent Recruitment Connectors** | **Prototype only** | `HrWorkspaceApiController::syncPortalCandidates()` currently simulates LinkedIn/Naukri/Indeed imports in-memory. Under PRD v3.0 rules, this must be replaced by `RecruitmentConnectorInterface`, an explicitly labelled `DemoTalentConnector`, `InternalCandidatePoolConnector`, and honest `Not Configured` status for unconnected external portals. **(Target of Vertical Slice 1)** |
| **Candidate Normalization, Deduplication & Explainable Matching** | Partially implemented | `HrCandidate` has email/phone deduplication and `RecruitmentPipelineService` has 5-criteria scoring. Missing cross-source `hr_sourcing_results` normalization, duplicate merging across connectors, and missing-field-neutral explainable scoring. **(Target of Vertical Slice 1)** |
| **AI Gateway Integration for HR (Gemini / LocalAiProvider)** | Partially implemented | Shared `GeminiAiProvider` and `LocalAiProvider` exist in `app/Services/AI/`. However, `HrAiIntelligenceService` currently uses deterministic regex/template logic rather than calling `GeminiAiProvider` with JSON schema validation and observable `hr_agent_executions`. |
| **Observable AI Agent Center (`hr_ai_agents`, `hr_agent_executions`)** | **Not implemented** | `HrAiUsageLog` tracks token/request counts only. No agent registry, per-step execution timeline, or policy enforcement engine yet. **(Observable `hr_agent_executions` starts in Vertical Slice 1)** |
| **Candidate Outreach & Approval Policies (Mode A/B/C)** | **Not implemented** | `WhatsAppCloudApi` and `EmailSupportChannelAdapter` exist in shared platform, but HR outreach campaigns, Mode A/B/C approval gates, and reply parsing are not yet built. **(Phase 2)** |
| **Queued Async Resume Parsing & Heavy AI Jobs** | Requires verification | `DocumentParser` (`smalot/pdfparser`) exists and works synchronously; Laravel queue worker configuration for async HR jobs needs verification and dedicated Job classes. **(Phase 2)** |
| **Isolated Demo Tenant (`NovaTech Solutions Pvt. Ltd.`)** | **Not implemented** | `ApriloInfotechHrDemoSeeder` and `HrRichDemoDataSeeder` seed into `aprilo-infotech`. PRD v3.0 requires a dedicated, isolated fictional demo tenant (`NovaTech Solutions Pvt. Ltd.`, Hyderabad, 48 employees) that never contaminates real customer tenants. **(Target of Vertical Slice 1)** |
| **Next.js Dedicated HR Product Portals (Admin / Consultancy / Employee / Client)** | **Not implemented** | Currently HR console is mounted as a Vue 3 SPA at `/admin/hr` inside Laravel; Next.js (`e:\aprilo-infotech`) hosts marketing pages, `/support-portal`, and `/careers`. |

---

## 2. Critical Compliance Findings (Non-Negotiable Rules)

1. **Simulated Portal Sync (`syncPortalCandidates`):** Must be retired/replaced immediately with `RecruitmentConnectorInterface` so the UI never claims LinkedIn/Naukri/Indeed are live when no credentials are configured.
2. **Hardcoded Fallback KPI (`$avgMatchScore = 78`):** In `HrWorkspaceApiController::bootstrap()`, when `$screenings` is empty, it falls back to `78` instead of `null` / `0`. Must be fixed so real customer tenants never display fabricated metrics.
3. **API Key Hygiene in Shared `GeminiAiProvider`:** `GeminiAiProvider` contains a fallback env default; HR services must read `OrganizationSetting` / `config('services.gemini.key')` cleanly and fall back to deterministic structured analysis transparently (recording `execution_mode = deterministic_fallback`) when no key or network is available.
