---
name: feature-development
description: Standard 6-phase development lifecycle for implementing any Aprilo HR feature safely without regressions.
---

# Aprilo HR Feature Development Lifecycle

## Phase 1: Requirement Analysis
- Read the relevant section of `docs/PRD_v2.md`.
- Identify target personas across both **Direct Company** and **Multi-Client Consultancy** models.
- Define testable acceptance criteria and edge cases.

## Phase 2: Repository Investigation
- Locate existing routes (`routes/api.php`, `routes/web.php`), controllers, services (`app/Services/Hr/*`), models, and migrations.
- Identify reusable shared platform capabilities (Sanctum, RBAC, AI gateway, DocumentParser, WhatsApp/Teams, AuditLogger).
- Record sibling functionality (`aprilo-ai`, `aprilo-support`, `aprilo-ecommerce`) that must not regress.

## Phase 3: Design
- Define `/api/v1/hr/*` request/response contracts, validation rules, and RBAC + tenant-scoping rules.
- Design additive, non-breaking migrations and queued jobs for AI/document work.
- Define real backend verification gates for any compliance or onboarding workflow.

## Phase 4: Implementation
- Implement backend changes in modular services/controllers.
- Implement frontend changes against the approved API contract without duplicating backend security logic.
- Avoid unrelated refactoring.

## Phase 5: Verification
- Run targeted PHPUnit tests and sibling regression tests.
- Verify tenant isolation, consultancy-client scoping, and 403/422 error handling.
- Inspect `git diff` before reporting completion.

## Phase 6: Completion Report
Report: requirement implemented, files changed, DB/API changes, actual test commands & pass counts, security notes, and known limitations.
