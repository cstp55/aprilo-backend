# Aprilo HR — Full Repository Implementation Audit

**Audit Date:** 2026-12-13  
**Repositories Audited:**
- Backend & Internal HR Console: `E:\aprilo\product\backend` (Laravel 13.19.0, PHP 8.5.8, MySQL, Sanctum ^4.3, Vite 8.4 + Vue 3 + Tailwind v4, PHPUnit 12.5.31)
- Marketing & Public Portals: `e:\aprilo-infotech` (Next.js 16.3.5, React 19, TypeScript, Tailwind CSS)

**Verified Test Baseline (`php artisan test --filter=Hr`):**
- **26 / 28 tests passing** (424 assertions) across all 9 HR feature test suites (`HrOperationsPhaseOneTest`, `HrOperationsPhaseTwoAndThreeTest`, `HrV2SprintTwoTest`, `HrV2SprintThreeTest`, `HrV2SprintFourAndFiveTest`, `HrV2SprintSixTest`, `HrV3VerticalSliceOneTest`, `HrWorkplaceOperationsAndSettingsTest`, `HrMailAndCopilotTest`).
- **2 pre-existing failures** in `SprintFourTeamsEscalationTest` (matched due to `hr_rep` in test method names): duplicate `organization_settings` insert on `organization_id` unique constraint.

**Status Classification:**
- **Implemented and verified:** Real DB schema, backend service/controller logic, UI wired to live APIs, and passing automated tests.
- **Partially implemented:** Core foundation exists, but key production workflows, RBAC gates, UI screens, or lifecycle transitions are incomplete.
- **Prototype only:** Simulated/stubbed behavior or non-production placeholder.
- **Not implemented:** Does not exist yet.
- **Requires verification:** Exists in shared platform code; not yet verified specifically for HR flows.

---

## 1. Phase 1 — Core Platform Audit

| Capability | Status | Evidence & Honest Gaps |
|---|---|---|
| **Multi-Tenant Auth, RBAC & HR Isolation** | Implemented and verified | `Organization`, `User`, `Role`, `Permission`, `CheckPermission`, `RecruitmentAccessService`. Dedicated HR roles isolated from chatbot/ecommerce. |
| **Autonomous Recruitment (v3 Vertical Slice 1)** | Implemented and verified | `hr_hiring_requirements`, `hr_requirement_skills`, `hr_source_connections`, `hr_sourcing_runs`, `hr_sourcing_results`, `hr_agent_executions`, `RequirementAnalystService`, `RequirementWorkflowService`, `DemoTalentConnector`, `InternalCandidatePoolConnector`, `RequirementSourcingPanel.vue`, `HrV3VerticalSliceOneTest`. |
| **Legacy Portal Sync (`syncPortalCandidates`)** | **Prototype only (Compliance Issue)** | `HrWorkspaceApiController::syncPortalCandidates()` + `HrApp.vue::syncPortal()` still generate hardcoded fake candidates (`Kunal Deshpande`, `Ritu Agarwal`) for LinkedIn/Naukri/Indeed. **Must be retired immediately.** |
| **Employee Directory** | Implemented and verified | `EmployeeDirectoryController`, `EmployeeDirectoryPanel.vue`, `HrEmployeeProfile`, `HrDepartment`. Missing: visual Organization Chart view. |
| **Asset Management & Immutable Asset Ledger** | Partially implemented | `hr_assets`, `hr_asset_events`, `AssetManagementController`, `AssetManagementPanel.vue` (verified in `HrWorkplaceOperationsAndSettingsTest`). **Gaps:** Missing `transfer`, `acknowledge`, `maintenance`, `retire`, and `dispose` transitions/endpoints; no depreciation calculation rules (book value stays flat); no warranty expiry alerts. |
| **Employee Asset Allocation** | Partially implemented | `assign` and `returnAsset` work with `hr_asset_events` logging. **Gaps:** No employee acknowledgement endpoint in ESS; no asset clearance gate wired into offboarding/resignation. |
| **Procurement & Purchase Orders** | Partially implemented | `hr_vendors`, `hr_purchase_orders`, `ProcurementController` (auto inventory check + 5-step linear advance + auto-register assets on `goods_received`), `ProcurementPanel.vue`. **Gaps:** No `reject`/`cancel` PO action; no role/threshold-based approval matrix enforcement; no GRN/PO print view. |
| **Workflow Approvals & Unified Approval Engine** | Partially implemented | Separate approval flows exist for Leaves, WFH, Special Requests, Offers, Requirements, and POs; `WorkflowAutomationService` + `WorkflowStudioPanel.vue` exist. **Gaps:** No unified `hr_approval_requests` / `hr_approval_rules` Approval Matrix engine or unified Command Center "Approvals / My Tasks" inbox. |
| **Admin Dashboard (Workplace Overview)** | Partially implemented | `ExecutiveDashboard.vue` covers HR Overview and `ResourceIntelligencePanel.vue` shows resource KPIs, but there is no dedicated **Admin Overview** (asset utilization, expiring warranties, pending POs, maintenance queue, low-stock consumables). |
| **Secured HR Mail Inbox & Live DB AI Co-Pilot** | Implemented and verified | `HrMailController`, `HrMailService`, `HrCopilotController`, `HrCopilotService`, `HrMailInboxPanel.vue`, `HrMailAndCopilotTest`. |

---

## 2. Phase 2 — Operational Automation Audit

| Capability | Status | Evidence & Honest Gaps |
|---|---|---|
| **Inventory & Consumables** | **Not implemented** | Only serialized `hr_assets` exist. No SKU-based consumable stock items, reorder thresholds, or stock-in/stock-out ledger. |
| **Vendor Management** | Partially implemented | `hr_vendors` table + create/list in `ProcurementController`. Missing: edit, status toggle, contracts, SLA, maintenance linkage, dedicated Vendor Management panel. |
| **Expense Management** | **Not implemented** | No `hr_expenses` / `hr_expense_claims` table, receipt storage, policy caps, approval routing, or reimbursement tracking. |
| **Onboarding Automation (eKYC + Agreements)** | Implemented and verified | `OnboardingVerificationService`, masked+hashed PAN/Aadhaar, SHA-256 digital agreement signing (`OnboardingAgreementController`), `OnboardingPipelinePanel.vue`. |
| **Offboarding Automation** | Partially implemented | `HrResignation` + checklists exist, but offboarding does **not** enforce asset-return clearance or auto-generate `hr_employee_liabilities` for unreturned equipment. |
| **Maintenance & Warranties** | **Not implemented** | `warranty_expiry_date` column exists on `hr_assets`, but there is no `hr_asset_maintenance` table, repair cost tracking, vendor dispatch, or warranty alert feed. |
| **Document Studio** | Partially implemented | `HrDocumentTemplate`, `HrIssuedDocument`, `IdCard`, Blade print views (`print-offer`, `print-document`). Missing: visual template builder, policy library, compliance calendar, server-side PDF renderer. |
| **Candidate Outreach (Mode A/B/C)** | Partially implemented | `CandidateLifecycleMailerService` sends transactional lifecycle emails; shared `WhatsAppCloudApi` exists. Missing: outreach campaigns, Mode A/B/C approval gates, and reply tracking. |

---

## 3. Phase 3 — Enterprise Intelligence Audit

| Capability | Status | Evidence & Honest Gaps |
|---|---|---|
| **Year-by-Year Workforce Analytics** | Implemented and verified | `ResourceIntelligenceController::index()` computes real 5-year SQL hires/exits/headcount (`ResourceIntelligencePanel.vue`). |
| **Asset Valuation & Depreciation** | Partially implemented | `purchase_cost` and `current_book_value` exist, but there are no depreciation rules (straight-line / WDV, useful life, salvage value) or historical valuation snapshots (`hr_asset_valuations`). |
| **Employee Recoverables & Liabilities** | Implemented and verified | `hr_employee_liabilities`, `storeLiability`, `recordRecovery`, `ResourceIntelligencePanel.vue`. |
| **Procurement Analytics** | Partially implemented | Basic PO counts & spend totals exist in `ProcurementController`. Missing: spend-by-vendor, spend-by-category, approval cycle-time, and YoY procurement trends. |
| **Compliance Management** | **Not implemented** | No compliance calendar, statutory filings tracker, or policy acknowledgement ledger. |
| **Consultancy Workspace** | Partially implemented | Backend models/controllers (`HrConsultancy`, `HrConsultancyClient`, `HrClientContact`, `HrServiceAssignment`, `ConsultancyController`, `ConsultancyAnalyticsController`) are verified in tests, **but no Consultancy Workspace UI panel exists yet**. |

---

## 4. Immediate Non-Negotiable Fixes Required

1. **Retire `HrWorkspaceApiController::syncPortalCandidates()`** and its UI trigger in `HrApp.vue` — replace with honest redirect/link to the `RecruitmentConnectorInterface` Source Center so simulated LinkedIn/Naukri/Indeed candidates are never injected into customer tenants.
2. **Fix `SprintFourTeamsEscalationTest`** duplicate `organization_settings` creation so the full test suite is 100% green.
3. **Prevent over-permissive PO approvals** — `ProcurementController::advanceOrder()` currently allows any user with `hr.dashboard.view` to advance a PO through every stage; route it through proper approval rules/permissions and add `reject`/`cancel`.
