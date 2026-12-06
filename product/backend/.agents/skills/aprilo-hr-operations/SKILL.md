---
name: aprilo-hr-operations
description: Authoritative PRD v2.0 architecture, business logic, RBAC & consultancy-client isolation rules, database schema, and API guide for Aprilo HR in E:\aprilo\product\backend. Read before modifying any HR, Recruitment/ATS, Consultancy, AI Resume Intelligence, Workflow, or Employee Self-Service feature.
---

# Aprilo HR — Agent Development Skill (PRD v2.0 Aligned)

## 1. Authoritative Specification & Product Vision
- **Primary Spec:** `docs/PRD_v2.md`
- **Gap Analysis & Sprint Backlog:** `docs/PRD_v2_RECONCILIATION_AND_BACKLOG.md`
- **Release History:** `docs/RELEASES.md`

Aprilo HR is an **AI-powered HR Operations & Recruitment Automation SaaS** supporting two operating models without data leakage:
1. **Model A — Direct Company:** `Company → HR Admin → Recruiter / Manager → Employee / Candidate`
2. **Model B — HR Consultancy:** `HR Consultancy → Client Organizations → Recruiters → Candidates / Employees`

## 2. Architecture & Platform Preservation Rules (NEVER VIOLATE)
1. **Reuse Shared Aprilo Platform Services:** Always reuse existing Laravel `organizations`, `users`, `roles`, `permissions`, `products`, `plans`, `subscriptions`, Razorpay billing, `GeminiAiProvider`/`LocalAiProvider`, `DocumentParser`, `WhatsAppCloudApi`, `TeamsIntegrationService`, `AuditLogger`, and dynamic form/SLA engines.
2. **Frontend Split (PRD v2.0):**
   - **Laravel Blade (and existing internal Vue 3 HR console at `/admin/hr`):** Platform administration, org settings, HR configuration, internal ops.
   - **Next.js + TypeScript:** Recruitment Workspace, Consultancy Portal, Client Portal, Public Career Pages (`/careers/{slug}`), and Employee Self-Service Portal — consuming versioned `/api/v1/hr/*` Laravel APIs.
3. **Modular Controllers & Services:** Never bloat `AdminConsoleController`. Keep HR domain logic inside `app/Services/Hr/*`, queued jobs (`app/Jobs/Hr/*`), Laravel Policies (`app/Policies/Hr/*`), and dedicated controllers.
4. **Strict RBAC & Multi-Dimensional Scoping:**
   - Role name alone NEVER grants cross-client or cross-tenant access.
   - Always enforce: `organization_id` + `consultancy_client_id` (when applicable) + assigned recruiter/job + confidentiality flag (`is_confidential`).
   - `hr_admin` must NEVER receive `chatbot`, `widget.*`, `live_chat.*`, or `ecommerce.*` permissions.
5. **AI Governance Rules:**
   - Structured JSON output with schema validation, model/prompt version tracking, and per-tenant usage metering.
   - **Human-in-the-loop:** AI scores are decision support only — NEVER auto-reject candidates solely on AI score, and NEVER score on protected personal characteristics.
   - Store resumes and sensitive documents in **private object storage**, never public paths.
   - Store timestamps in **UTC** and use **ISO currency codes**.

## 3. Existing Code Map (Implemented Baseline)
- **Migrations:**
  - `database/migrations/2026_12_06_000001_create_hr_operations_phase_one_tables.php` (Departments, Employee Profiles, Leave Types/Balances, Special Requests)
  - `database/migrations/2026_12_06_000002_create_hr_phase_two_and_three_tables.php` (Checklists, Resignations, Document Templates/Issued Docs, Job Postings, Candidates)
- **Services:** `app/Services/Hr/HrOperationsService.php`, `app/Services/Hr/HrAutomationService.php`
- **Controllers:** `HrAdminController`, `HrWorkspaceApiController`, `EmployeeSelfServiceController`
- **Internal Vue 3 Console:** `resources/js/hr/HrApp.vue` + `resources/views/admin/hr/dashboard.blade.php`
- **Demo Seeder:** `database/seeders/ApriloInfotechHrDemoSeeder.php` (Organization: `Aprilo Infotech`, 8 accounts across Owner, HR Admin, Eng Manager, Developers, QA, New Joiner, Exiting Staff)

## 4. Planned PRD v2.0 Upgrade Sequence
- **Sprint 2:** Non-breaking migrations for Consultancy (`hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`) + Candidate/Application separation (`hr_applications`, `hr_application_stage_history`, `hr_candidate_documents`, `hr_candidate_consents`, `hr_candidate_screenings`) + versioned `/api/v1/hr/*` REST APIs & Policies.
- **Sprint 3:** Queued AI Resume Parser (`DocumentParser` + LLM JSON schema) & Configurable 5-Criteria AI Matching + AI JD Generator.
- **Sprint 4–5:** 14-stage Pipeline, Interviews & Scorecards, Offer Approval & Candidate Acceptance, Public Career Portal (Next.js).
- **Sprint 6–7:** Consultancy Workspace, Client Portal, Workflow Automation Engine, Cross-Tenant Security Hardening.

## 5. Verification Commands
```powershell
Set-Location E:\aprilo\product\backend
npm run build
php artisan migrate --force
php artisan db:seed --class=ApriloInfotechHrDemoSeeder --force
php artisan test --filter="HrOperationsPhaseOneTest|HrOperationsPhaseTwoAndThreeTest|RolesAndPermissionsTest|AdminConsoleTest|UserDashboardTest"
```
