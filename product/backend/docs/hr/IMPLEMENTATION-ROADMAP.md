# Aprilo HR — Phased Implementation Roadmap

**Updated:** 2026-12-13  
Execution follows incremental, verified vertical slices — zero dead buttons, zero fabricated metrics, full PHPUnit + build verification at every milestone.

---

## Phase 1 — Core Platform Hardening & Shared Engines (Active)

### Slice 1A: Compliance Fixes + Complete Asset Lifecycle & Procurement Hardening
1. **Retire simulated `syncPortalCandidates()`** in `HrWorkspaceApiController` & `HrApp.vue`; replace with honest Source Center routing.
2. **Fix `SprintFourTeamsEscalationTest`** duplicate `organization_settings` insert so the test suite is 100% green.
3. **Complete Immutable Asset Ledger (`AssetManagementController` + `AssetService`)**:
   - Add `transfer`, `acknowledge`, `sendToMaintenance`, `retire`, and `dispose` endpoints — every transition appends an immutable `HrAssetEvent`.
   - Add depreciation rule fields (`depreciation_method`, `useful_life_months`, `salvage_value`) and `hr_asset_valuations` historical snapshot support.
   - Surface warranty expiry alerts (expiring within 30/60 days) and full asset timeline drawer in `AssetManagementPanel.vue`.
4. **Harden Procurement (`ProcurementController`)**:
   - Add `reject` and `cancel` PO transitions with reason & actor audit.
   - Enforce permission checks on approval transitions and add vendor edit/deactivate.
5. **Unified Approval Engine (`hr_approval_rules`, `hr_approval_requests`, `ApprovalEngineService`)**:
   - Reusable approval engine wired into Purchase Orders, Leaves, WFH, Special Requests, and ready for Expenses.
   - Unified **Approvals & My Tasks** queue + dedicated **Admin Overview** (workplace KPIs: asset utilization, expiring warranties, pending POs, recoverables, pending approvals).
6. **Clean 9-Section Navigation Architecture** in `NavigationService.php` (only exposing backed, functional routes — zero dead links).
7. **Verification:** Feature tests for all new asset transitions, valuation ledger, PO rejection, approval engine, RBAC, and tenant isolation + Vite production build.

---

## Phase 2 — Operational Automation
1. **Inventory & Consumables**: `hr_consumable_items`, `hr_consumable_transactions`, reorder alerts, and Consumables panel.
2. **Maintenance & Warranties**: `hr_asset_maintenance` tickets linked to `HrAsset` and `HrVendor`, repair cost rollups, and warranty tracking.
3. **Expense Management**: `hr_expense_claims` + `hr_expense_items` routed through `ApprovalEngineService` with receipt uploads in private storage.
4. **Offboarding Asset Clearance**: Wire `HrResignation` clearance to check assigned `hr_assets` and optionally create `hr_employee_liabilities` for unreturned equipment.
5. **Candidate Outreach (Mode A/B/C)**: Approval-gated Email & WhatsApp candidate outreach with reply logging.
6. **Document Studio Enhancements**: Template versioning, policy library, and server-side PDF export.

---

## Phase 3 — Enterprise Intelligence & Consultancy Workspace
1. **Consultancy Workspace UI**: Build the multi-client consultancy UI panel on top of the already-verified `ConsultancyController` & `ConsultancyAnalyticsController` APIs.
2. **Procurement & Asset Analytics**: Spend by vendor/category, PO cycle-time, YoY depreciation & book-value curves.
3. **Compliance Management**: `hr_policies`, `hr_policy_acknowledgements`, and `hr_compliance_items` Compliance Calendar.
4. **Organization Chart & Modern ESS**: Visual reporting hierarchy and unified Employee Self-Service portal (including asset acknowledgement & expense submission).
5. **Isolated Demo Tenant (`NovaTech Solutions Pvt. Ltd.`)**: Dedicated fictional Hyderabad tenant (48 employees, 5 departments, 5 jobs, guided 4-Java-developer workflow, assets, POs, and liabilities) strictly isolated from customer tenants.
