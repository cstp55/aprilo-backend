# Aprilo HR Quality & Regression Verification Runner
param(
    [switch]$Full
)

$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $PSScriptRoot)

Write-Host "==> Running Aprilo HR & RBAC Test Suite..." -ForegroundColor Cyan
if ($Full) {
    php artisan test
} else {
    php artisan test --filter="HrMailAndCopilotTest|HrWorkplaceOperationsAndSettingsTest|HrV3VerticalSliceOneTest|HrV2SprintSixTest|HrV2SprintFourAndFiveTest|HrV2SprintThreeTest|HrV2SprintTwoTest|HrOperationsPhaseOneTest|HrOperationsPhaseTwoAndThreeTest|RolesAndPermissionsTest|AdminConsoleTest|UserDashboardTest"
}

if ($LASTEXITCODE -ne 0) {
    Write-Error "Quality check failed: PHPUnit tests returned exit code $LASTEXITCODE"
    exit $LASTEXITCODE
}

Write-Host "==> All Aprilo HR quality checks passed!" -ForegroundColor Green
