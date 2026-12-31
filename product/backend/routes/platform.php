<?php

use App\Http\Controllers\Api\V1\Platform\PlatformController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Aprilo Platform Control Plane API (additive; appended via one require)
|--------------------------------------------------------------------------
*/
Route::prefix('v1/platform')->group(function () {
    // Public: verification keyring (public keys only)
    Route::get('/keys', [PlatformController::class, 'keys'])->middleware('throttle:platform-public');

    // Application plane pull (service token checked in controller)
    Route::get('/snapshots/{tenantCode}', [PlatformController::class, 'snapshot'])->middleware('throttle:platform-pull');

    // Super admin
    Route::middleware(['auth:sanctum', 'throttle:platform-admin'])->group(function () {
        Route::get('/tenants', [PlatformController::class, 'tenants']);
        Route::post('/tenants', [PlatformController::class, 'registerTenant']);
        Route::post('/licences', [PlatformController::class, 'issueLicence']);
        Route::post('/licences/{licenceId}/revoke', [PlatformController::class, 'revokeLicence']);
        Route::get('/extensions', [PlatformController::class, 'extensions']);
    });
});
