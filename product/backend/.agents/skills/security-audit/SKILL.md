---
name: security-audit
description: Read-only security audit checklist for Aprilo HR covering multi-tenant IDOR, consultancy-client isolation, eKYC PII masking, private storage, and AI governance.
---

# Aprilo HR Security Audit Procedure

Run this checklist before approving any PR or Sprint milestone:

1. **IDOR & Tenant Scoping:** Check every controller route-model binding (`{job}`, `{candidate}`, `{application}`, `{checklist}`, `{verification}`, `{item}`) to verify `organization_id` and `RecruitmentAccessService` checks run BEFORE returning data or mutating state.
2. **Consultancy-Client Isolation:** Confirm `consultancy_recruiter` cannot read or write jobs/candidates/applications for clients without an active `hr_service_assignments` row.
3. **Client Portal Gating:** Confirm `client_admin` and `client_hiring_manager` receive `403` on any `HrApplication` with `submitted_to_client = false`.
4. **Sensitive Data & Private Storage:** Confirm PAN/Aadhaar are stored masked + hashed (`document_number_masked`, `document_number_hash`), never plaintext, and all uploaded resumes/KYC files live under `private/hr/...` on the `local` disk.
5. **AI Safety:** Confirm no code auto-rejects candidates based solely on `match_score`, all AI calls log to `hr_ai_usage_logs`, and no cross-tenant data enters prompts.
6. **Workflow Integrity:** Confirm no endpoint allows bypassing `OnboardingVerificationService` gates.
