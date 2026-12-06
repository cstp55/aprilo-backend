---
name: laravel-development
description: Conventions for building Laravel 13 / PHP 8.5 REST APIs, services, RBAC policies, and queued jobs in Aprilo HR.
---

# Aprilo HR Laravel Backend Conventions

1. **Routing:** Place versioned REST APIs in `routes/api.php` under `Route::prefix('v1/hr')->middleware('auth:sanctum')` with explicit `permission:*` middleware on every route.
2. **Controllers:** Keep controllers thin under `app/Http/Controllers/Api/V1/Hr/`. Delegate business rules to `app/Services/Hr/*`. Never add HR logic to `AdminConsoleController`.
3. **Authorization:** Always check `RecruitmentAccessService::canAccessOrganization()`, `canAccessJob()`, or `canAccessApplication()` before reading or mutating tenant-owned models.
4. **Data Integrity:** Use UUID primary keys (`HasUuids`), UTC timestamps, ISO 3-letter currency codes (`INR`, `USD`, etc.), and `DB::transaction()` for multi-table writes.
5. **Private Storage:** Store resumes and eKYC proofs on the `local` disk under `private/hr/...` — never in `public/`.
6. **AI Calls:** Meter every AI call in `hr_ai_usage_logs` with `feature`, `model_name`, `prompt_version`, `status`, `tokens_estimated`, and `latency_ms`.
7. **Formatting:** Run `./vendor/bin/pint --dirty` when formatting modified PHP files.
