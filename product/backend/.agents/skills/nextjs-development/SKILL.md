---
name: nextjs-development
description: Standards for building Aprilo HR Next.js 16 + TypeScript portals consuming versioned /api/v1/hr APIs.
---

# Aprilo HR Next.js Portal Development

1. **Workspace Location:** External portals (Recruitment Workspace, Consultancy Portal, Client Portal, Public Career Pages `/careers/[slug]`, Employee Self-Service) live in `e:\aprilo-infotech` (Next.js 16.3.5 + React 19 + TypeScript 5).
2. **API Contract First:** Consume only documented `/api/v1/hr/*` endpoints. Never assume undocumented fields.
3. **State Completeness:** Every screen must handle loading, empty (with clear action), validation error (`422` field/gate messages), forbidden (`403`), and success feedback states.
4. **No Frontend-Only Security:** UI hiding is for UX only; always rely on Laravel Sanctum + RBAC + tenant-scoped backend responses.
5. **Onboarding UX Rule:** Never render an onboarding compliance step as a blind checkbox — display its real verification status (`pending_review`, `verified`, `blocked`, `rejected`), exact `blocked_reason`, eKYC review action, and chronological pipeline logs.
