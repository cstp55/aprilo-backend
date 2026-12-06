---
name: database-migrations
description: Safe MySQL migration rules for Aprilo HR to protect existing multi-tenant production data.
---

# Aprilo HR Database Migration Safety

1. **Inspect First:** Always read existing migrations in `database/migrations/` before creating a new one to avoid duplicate tables or column collisions.
2. **Additive & Non-Breaking:** Prefer adding nullable columns or new tables with backfill logic over renaming/dropping live columns.
3. **Tenant Ownership:** Every new HR table MUST include `organization_id` (foreignUuid constrained to `organizations`) unless it is strictly a child table linked via cascade foreign key (e.g. `hr_checklist_items`).
4. **Indexing & Uniqueness:** Index `organization_id`, `status`, `normalized_email`, `normalized_phone`, and composite tenant-scoped unique constraints.
5. **Rollback:** Always write an accurate `down()` method that drops foreign keys before dropping columns/tables.
6. **Production Guard:** Never run `migrate:fresh` or migrations against production without explicit human approval.
