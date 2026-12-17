# Aprilo HR — Database Gap Analysis

**Updated:** 2026-12-13

## 1. Existing HR Schema (13 Migrations Applied & Verified)

1. `2026_12_06_000001_create_hr_operations_phase_one_tables.php`: `hr_departments`, `hr_employee_profiles`, `hr_leave_types`, `hr_leave_balances`, `hr_special_requests`, leave/WFH updates.
2. `2026_12_06_000002_create_hr_phase_two_and_three_tables.php`: `hr_checklists`, `hr_checklist_items`, `hr_resignations`, `hr_document_templates`, `hr_issued_documents`, `hr_job_postings`, `hr_candidates`.
3. `2026_12_06_000003_create_hr_v2_consultancy_and_recruitment_tables.php`: `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`, `hr_candidate_documents`, `hr_candidate_consents`, `hr_applications`, `hr_application_stage_history`, `hr_candidate_screenings`.
4. `2026_12_06_000004_create_hr_v2_sprint_three_ai_and_kyc_tables.php`: `hr_employee_verifications`, `hr_onboarding_pipeline_logs`, `hr_ai_usage_logs`.
5. `2026_12_06_000005_create_hr_v2_interviews_and_offers_tables.php`: `hr_interviews`, `hr_interviewers`, `hr_interview_feedback`, `hr_offers`, `hr_offer_approvals`.
6. `2026_12_06_000006_create_hr_v2_workflow_automation_tables.php`: `hr_workflow_definitions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, `hr_automation_tasks`.
7. `2026_12_06_000007_create_hr_v3_requirement_sourcing_tables.php`: `hr_hiring_requirements`, `hr_requirement_skills`, `hr_source_connections`, `hr_sourcing_runs`, `hr_sourcing_results`, `hr_agent_executions`.
8. `2026_12_06_000008_add_workflow_steps_and_requirement_workflow_link.php`: Workflow step definitions & requirement-workflow linkage.
9. `2026_12_06_000009_create_hr_settings_assets_procurement_liabilities_tables.php`: `hr_organization_settings`, `hr_vendors`, `hr_purchase_orders`, `hr_assets`, `hr_asset_events`, `hr_employee_liabilities`.
10. `2026_12_06_000010_create_hr_mail_tables.php`: `hr_mail_accounts`, `hr_mail_messages`.
11. `2026_12_06_000011_add_ai_fit_category_to_hr_candidates.php`: AI fit categorization on `hr_candidates`.
12. `2026_12_06_000012_create_hr_onboarding_agreements_table.php`: `hr_onboarding_agreements` (SHA-256 digital signing).
13. `2026_12_06_000013_create_hr_demo_requests_table.php`: `hr_demo_requests`.

---

## 2. Schema Gaps by Phase (Additive Only)

| Entity / Table | Phase | Current State | Design Notes |
|---|---|---|---|
| `hr_approval_rules` & `hr_approval_requests` | **Phase 1** | **Missing** | Shared Approval Engine across HR (leaves, offers, requirements), Procurement (POs by amount threshold), and Expenses. Polymorphic `approvable_type` / `approvable_id`, multi-step approver chain, SLA due_at, audit trail. |
| `hr_assets` depreciation columns + `hr_asset_valuations` | **Phase 1 / 3** | **Missing** | Add nullable `depreciation_method` (`straight_line`, `wdv`, `none`), `useful_life_months`, `salvage_value`, `acknowledged_at` to `hr_assets`. Add immutable `hr_asset_valuations` ledger preserving historical period valuation snapshots instead of overwriting history. |
| `hr_purchase_orders` rejection/GRN columns | **Phase 1** | **Partial** | Add nullable `rejected_by`, `rejected_at`, `rejection_reason`, `grn_number` to `hr_purchase_orders`. |
| `hr_consumable_items` & `hr_consumable_transactions` | **Phase 2** | **Missing** | SKU-based Inventory & Consumables master + immutable stock-in / stock-out / adjustment ledger with `reorder_level` alerts. |
| `hr_asset_maintenance` | **Phase 2** | **Missing** | Maintenance tickets linked to `hr_assets` and `hr_vendors` (issue type, warranty claim flag, repair cost, status, completed_at). |
| `hr_expense_claims` & `hr_expense_items` | **Phase 2** | **Missing** | Employee & travel expense claims with receipt storage (`private/hr/expenses/...`), category caps, linked to shared `hr_approval_requests`. |
| `hr_outreach_policies` & `hr_outreach_messages` | **Phase 2** | **Missing** | Mode A/B/C candidate outreach policies, drafts, channel delivery, and reply tracking. |
| `hr_policies`, `hr_policy_acknowledgements`, `hr_compliance_items` | **Phase 3** | **Missing** | Policy library, employee acknowledgement tracking, and statutory Compliance Calendar with due dates & evidence uploads. |
| `hr_document_layouts` | **Phase 3** | **Missing** | Visual Document Studio JSON template layouts for letters & ID cards. |

---

## 3. Non-Destructive Guarantee
All new migrations are strictly additive (`Schema::create` or nullable columns on existing tables). Zero existing columns or tables are dropped or destructively altered.
