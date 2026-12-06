# Aprilo HR — Coding Standards

- **PHP / Laravel:** Strict types where practical, thin controllers, domain logic in `app/Services/Hr/*`, UUID primary keys (`HasUuids`), Laravel Pint formatting (`./vendor/bin/pint --dirty`).
- **No Monolith Controllers:** Do not add new HR features to `AdminConsoleController`.
- **Security by Default:** Never trust client-supplied `organization_id` without checking `RecruitmentAccessService::canAccessOrganization()`.
- **No Fake Checkboxes:** Every compliance or onboarding step must enforce a backend verification gate in `OnboardingVerificationService` and record an immutable entry in `hr_onboarding_pipeline_logs`.
- **AI Hygiene:** Validate AI outputs, never auto-reject candidates on AI score alone, and log every invocation to `hr_ai_usage_logs`.
