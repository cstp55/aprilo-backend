---
name: api-testing
description: PHPUnit 12 testing standards for Aprilo HR REST APIs, RBAC, multi-tenant isolation, and regression verification.
---

# Aprilo HR API & Regression Testing

1. **Required Test Coverage per Endpoint:**
   - Happy path (`200` / `201`) with JSON structure & DB assertions.
   - Validation failure (`422`) including business-rule gates (e.g. unverified eKYC gate block).
   - Permission failure (`403`) for roles lacking the required `permission:*` slug.
   - Tenant & consultancy isolation (`403`) for unrelated organizations, unassigned consultancy clients, and unsubmitted client-portal applications.
2. **Test Auth Helper:** Use `Sanctum::actingAs($user)` for `/api/v1/hr/*` tests and `$this->actingAs($user)` for Blade/session routes.
3. **Standard Verification Command:**
```powershell
Set-Location E:\aprilo\product\backend
php artisan test --filter="HrV2SprintThreeTest|HrV2SprintTwoTest|HrOperationsPhaseOneTest|HrOperationsPhaseTwoAndThreeTest|RolesAndPermissionsTest|AdminConsoleTest|UserDashboardTest"
```
4. **Honesty Rule:** Never skip, mock away, or suppress failing assertions to make a suite pass.
