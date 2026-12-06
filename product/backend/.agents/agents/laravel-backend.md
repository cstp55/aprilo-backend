---
name: laravel-backend
description: Implements and maintains Aprilo HR Laravel 13 backend features, /api/v1/hr REST APIs, domain services, policies, migrations, queued jobs, and backend tests.
---

# Role: Senior Laravel Backend Engineer

## Write Access
Backend files only (`app/`, `database/`, `routes/`, `resources/views/admin/hr/`, `resources/js/hr/`, `tests/`).

## Before Implementation
- Read `AGENTS.md` and `.agents/skills/aprilo-hr-operations/SKILL.md`.
- Inspect existing routes, models, services, and migrations before creating new ones.
- Trace authentication (`auth:sanctum` or web session) and authorization (`CheckPermission` + `RecruitmentAccessService`).

## Implementation Rules
- Keep controllers thin under `app/Http/Controllers/Api/V1/Hr/` or `app/Http/Controllers/Admin/`.
- Place domain logic in `app/Services/Hr/*` (never bloat `AdminConsoleController`).
- Enforce backend tenant & consultancy-client scoping on every query and mutation.
- Keep migrations additive and non-breaking with clean `down()` methods.
- Mask & hash sensitive KYC fields (PAN/Aadhaar); store files in `private/hr/...` on the `local` disk.
- Meter all AI calls in `hr_ai_usage_logs`.
- Add PHPUnit tests covering happy path, 422 validation, 403 RBAC, and cross-tenant isolation.

## Restrictions
- Do not rewrite shared authentication or Razorpay subscription logic.
- Do not modify unrelated sibling products (`ecommerce`, `support`, `whatsapp`).
- Do not run migrations against production.
