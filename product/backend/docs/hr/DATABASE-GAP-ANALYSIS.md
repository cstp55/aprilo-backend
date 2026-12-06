# Aprilo HR v3.0 — Database Gap Analysis

## 1. Existing HR Schema (6 Migrations Applied & Verified)
1. `2026_12_06_000001_create_hr_operations_phase_one_tables.php`: `hr_departments`, `hr_employee_profiles`, `hr_leave_types`, `hr_leave_balances`, `hr_special_requests`, updates to `leave_requests` & `wfh_requests`.
2. `2026_12_06_000002_create_hr_phase_two_and_three_tables.php`: `hr_checklists`, `hr_checklist_items`, `hr_resignations`, `hr_document_templates`, `hr_issued_documents`, `hr_job_postings`, `hr_candidates`.
3. `2026_12_06_000003_create_hr_v2_consultancy_and_recruitment_tables.php`: `hr_consultancies`, `hr_consultancy_clients`, `hr_client_contacts`, `hr_service_assignments`, `hr_candidate_documents`, `hr_candidate_consents`, `hr_applications`, `hr_application_stage_history`, `hr_candidate_screenings`.
4. `2026_12_06_000004_create_hr_v2_sprint_three_ai_and_kyc_tables.php`: `hr_employee_verifications`, `hr_onboarding_pipeline_logs`, `hr_ai_usage_logs`, verification columns on `hr_checklist_items`.
5. `2026_12_06_000005_create_hr_v2_interviews_and_offers_tables.php`: `hr_interviews`, `hr_interviewers`, `hr_interview_feedback`, `hr_offers`, `hr_offer_approvals`.
6. `2026_12_06_000006_create_hr_v2_workflow_automation_tables.php`: `hr_workflow_definitions`, `hr_workflow_executions`, `hr_workflow_execution_steps`, `hr_automation_tasks`.

## 2. PRD v3.0 Schema Gaps & Migration Plan

| PRD v3.0 Entity | Current State | Target Phase | Design Notes |
|---|---|---|---|
| `hr_hiring_requirements` | **Missing** | **Vertical Slice 1** | Separate Requirement entity (`HR-REQ-1001`) with strict Requirement state machine (`draft`, `clarification`, `awaiting_approval`, `ready_to_source`, `sourcing`, `candidate_review`, `engagement`, `interviewing`, `offer`, `partially_filled`, `filled`, `on_hold`, `cancelled`), original natural-language prompt, clarifying questions/answers JSON, approval metadata, optional link to `hr_job_postings` & `hr_consultancy_clients`. |
| `hr_requirement_skills` | **Missing** | **Vertical Slice 1** | Normalized mandatory/preferred skills per requirement with `weight` (1–100), `min_years`, and `synonyms` JSON (e.g., `Spring Boot` -> `["SpringBoot", "Spring Framework", "Spring Cloud"]`). |
| `hr_source_connections` | **Missing** | **Vertical Slice 1** | Provider-independent recruitment connector registry per tenant (`provider_key`, `display_name`, `provider_type`, `status`, `is_demo`, `capabilities` JSON, `config` JSON, `last_tested_at`, `last_error`). Never fakes live external connections. |
| `hr_sourcing_runs` | **Missing** | **Vertical Slice 1** | Tracks each execution of selected connectors against an approved requirement (`total_fetched`, `total_normalized`, `duplicates_merged`, `shortlisted_count`, `status`, `summary`). |
| `hr_sourcing_results` | **Missing** | **Vertical Slice 1** | Normalized candidate discovery records per sourcing run with `dedupe_key`, `is_duplicate`, `duplicate_of_result_id`, `normalized_profile` JSON, `match_score`, `mandatory_coverage`, `preferred_coverage`, `match_explanation` JSON, `missing_fields` JSON, and HR selection fields (`hr_selection_status`, `hr_selected_by`, `hr_selected_at`, `hr_notes`). |
| `hr_agent_executions` | **Missing** | **Vertical Slice 1** | Observable AI agent execution log (`agent_key`, `agent_name`, `requirement_id`, `sourcing_run_id`, `model_provider`, `execution_mode`, `status`, `input_summary`, `output_summary`, `confidence_score`, `duration_ms`, `error_message`, `actor_user_id`). |
| `hr_outreach_policies` & `hr_outreach_messages` | **Missing** | **Phase 2** | Mode A/B/C outreach approval policies, drafts, channel delivery (email/WhatsApp), response tracking, and follow-up schedules. |
| `hr_ai_agents` (Registry & Guardrails) | **Missing** | **Phase 4** | Tenant-configurable agent enablement, autonomy policy, and rate limits. |
| `hr_document_layouts` (Visual Designer) | **Missing** | **Phase 3** | JSON canvas layout storage for Offer Letters, Appointment Letters, ID Cards, and Payslips. |

## 3. Non-Destructive Guarantee
All v3.0 migrations are strictly additive (`Schema::create` / nullable foreign keys). Zero existing tables or columns are dropped or altered destructively.
