# Aprilo HR — API Conventions (`/api/v1/hr`)

- **Base Path:** `/api/v1/hr`
- **Authentication:** `auth:sanctum` Bearer token (and session auth for internal console `/admin/hr/api/*`).
- **Authorization:** Every route requires explicit `permission:<slug>` middleware PLUS server-side `RecruitmentAccessService` tenant/client verification.
- **Response Envelope:**
  - Success: `{ "data": ... }` (HTTP `200` / `201`)
  - Validation / Gate Block: Laravel standard `422` `{ "message": "...", "errors": { "field_or_gate": ["..."] } }`
  - Unauthorized Role / Cross-Tenant / Unsubmitted Client Resource: HTTP `403`
  - Duplicate Application: HTTP `409`
- **Timestamps & Currency:** Store UTC ISO-8601 timestamps; use 3-letter ISO currency codes (`INR`, `USD`, `GBP`, `AED`).
- **Sensitive Data:** Never return raw Aadhaar/PAN or private filesystem paths to unauthorized callers; expose masked values (`XXXX-XXXX-1234`, `ABXXXXX34F`).
