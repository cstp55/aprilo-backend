# Aprilo HR — Reusable Shared Infrastructure & Components

**Updated:** 2026-12-13

Per the shared-infrastructure architecture mandate, Aprilo HR extends one unified platform rather than creating disconnected mini-apps.

## 1. Shared Master Data (Single Source of Truth)
- **Employee Master:** `User` + `HrEmployeeProfile` + `IdCard` (`EmployeeDirectoryController`, `HrOperationsService`).
- **Organization Master:** `Organization`, `OrganizationSetting`, `HrOrganizationSetting`, `HrDepartment`, `OrganizationEntitlement`.
- **Asset Master & Immutable Ledger:** `HrAsset` + `HrAssetEvent` (`registered`, `assigned`, `acknowledged`, `transferred`, `maintenance`, `returned`, `retired`, `disposed`).
- **Vendor Master:** `HrVendor` (shared across `HrPurchaseOrder`, `HrAsset`, and Phase 2 `HrAssetMaintenance`).
- **Auth, RBAC & Audit:** `Role`, `Permission`, `CheckPermission`, `RecruitmentAccessService`, `AuditLogger` / `AuditEvent`.

## 2. Shared Engines (Existing + Planned Extensions)
- **Workflow Engine (Existing):** `WorkflowAutomationService`, `HrWorkflowDefinition`, `HrWorkflowExecution`, `HrWorkflowExecutionStep`, `HrAutomationTask`, `WorkflowStudioPanel.vue`.
- **Approval Engine (To Unify in Phase 1):** Consolidate existing per-module approvals (Leaves, WFH, Special Requests, Offers, Requirements, POs) behind a reusable `ApprovalEngineService` (`hr_approval_rules` + `hr_approval_requests`) so Expenses, Contracts, and Purchase Orders reuse the same approval matrix and inbox.
- **AI Gateway & Agents (Existing):** `GeminiAiProvider`, `LocalAiProvider`, `RequirementAnalystService`, `HrCopilotService`, `CandidateIntakeEvaluationService`, `hr_agent_executions`, `hr_ai_usage_logs`.
- **Document & Parsing Engine (Existing):** `DocumentParser` (`smalot/pdfparser`), `HrDocumentTemplate`, `HrIssuedDocument`, `OnboardingAgreementController`, `print-offer.blade.php`, `print-document.blade.php`.
- **Notification & Channel Engine (Existing):** `CandidateLifecycleMailerService`, `HrMailService`, `WhatsAppCloudApi`, `TeamsIntegrationService`, `EmailSupportChannelAdapter`.
- **Analytics Layer (Existing):** `ResourceIntelligenceController`, `ConsultancyAnalyticsController`, SQL aggregations in `AssetManagementController` & `ProcurementController`.

## 3. Existing Frontend Modules (`E:\aprilo\product\backend\resources\js\hr\`)
- `HrApp.vue` — Main HR workspace shell
- `ExecutiveDashboard.vue` — HR Overview & KPIs
- `RequirementSourcingPanel.vue` — Conversational Requirement Builder, Connectors, Discovery Pool & Timeline
- `WorkflowStudioPanel.vue` — Workflow definitions & execution logs
- `EmployeeDirectoryPanel.vue` — Paginated directory & department filters
- `OnboardingPipelinePanel.vue` — Sequential eKYC & digital agreements
- `AssetManagementPanel.vue` — Asset register, assignment & return
- `ProcurementPanel.vue` — Vendors & PO lifecycle
- `ResourceIntelligencePanel.vue` — 5-year Workforce & Asset/Liability analytics
- `HrMailInboxPanel.vue` — Encrypted HR mailbox triage & candidate promotion
- `HrSettingsPanel.vue` — Branding, roles & demo/subscription gate
