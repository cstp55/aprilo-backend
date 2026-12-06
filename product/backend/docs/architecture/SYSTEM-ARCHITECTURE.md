# Aprilo HR — System Architecture

## 1. Platform Topology
- **System of Record:** Laravel `13.19.0` (PHP `8.5.8`) + MySQL (`E:\aprilo\product\backend`).
- **Internal Admin & Configuration Console:** Laravel Blade + Vite `8.4.1` + Vue `3` (`/admin/hr`).
- **External Portals:** Next.js `16.3.5` + TypeScript (`e:\aprilo-infotech`) consuming `/api/v1/hr/*`.
- **Shared Platform Modules (Reused):** Multi-tenant `Organization`, Sanctum `^4.3` + Session Auth, `Role`/`Permission`/`CheckPermission`, Razorpay Subscriptions, `GeminiAiProvider`/`LocalAiProvider`, `DocumentParser`, `WhatsAppCloudApi`, `TeamsIntegrationService`, `AuditLogger`.

## 2. Dual Operating Models
1. **Model A — Direct Company:** `Organization -> HR Admin / Recruiter / Manager -> Employees & Candidates`.
2. **Model B — HR Consultancy:** `Consultancy Org (hr_consultancies) -> Client Orgs (hr_consultancy_clients) -> Scoped Recruiters (hr_service_assignments) -> Client Portal (submitted_to_client = true)`.

## 3. Domain Modules (Implemented through Sprint 3)
- **Consultancy & Access:** `RecruitmentAccessService`, `ConsultancyController`.
- **Recruitment & ATS:** `JobController`, `CandidateController`, `ApplicationController`, `RecruitmentPipelineService` (14-stage immutable `hr_application_stage_history`, duplicate detection, 5-criteria weighted screening).
- **AI Recruitment Intelligence:** `HrAiIntelligenceService`, `AiIntelligenceController`, `hr_ai_usage_logs` (JD generator, private resume upload/parser, human correction).
- **Verifiable Onboarding & eKYC:** `OnboardingVerificationService`, `OnboardingPipelineController`, `hr_employee_verifications` (masked PAN/Aadhaar + human sign-off / future UIDAI adapter), `hr_onboarding_pipeline_logs`.
- **Core HR & ESS:** `HrAdminController`, `EmployeeSelfServiceController`, `HrOperationsService`, `HrAutomationService` (Departments, Employee Profiles, Leave Types/Balances, WFH, Special Requests, Printable Letter Templates, Resignations & Exit Clearance, ID Cards).
