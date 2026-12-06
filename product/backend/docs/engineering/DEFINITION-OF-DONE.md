# Aprilo HR — Definition of Done (DoD)

A task or Sprint milestone is **NOT done** until every item below is verified:

1. **Scope & Architecture:** Matches `docs/PRD_v2.md` and `AGENTS.md`; zero duplication of shared Aprilo platform services.
2. **Database Safety:** Migrations are additive, non-breaking, have clean `down()` rollbacks, and run cleanly via `php artisan migrate`.
3. **RBAC & Tenant Isolation:** Every new endpoint enforces `permission:*` middleware and server-side tenant/consultancy/client scoping.
4. **Tests Executed & Green:** PHPUnit feature tests cover happy path, `422` validation/gates, `403` RBAC, and `403` cross-tenant isolation, AND all existing Aprilo HR + RBAC + AdminConsole + UserDashboard regression tests pass.
5. **Security Review:** Checked against `.agents/skills/security-audit/SKILL.md` (no IDOR, no plaintext PII, private storage only, AI human-in-the-loop).
6. **Documentation Synced:** `docs/RELEASES.md` and relevant architecture/skill docs updated.
