<?php

use App\Http\Controllers\Admin\PlatformConsoleController;
use Illuminate\Support\Facades\Route;

/*
| Aprilo Platform Control Panel (SuperAdmin only; additive, loaded via one require in web.php)
*/
Route::middleware(['web', 'auth'])
    ->prefix('admin/super/platform')
    ->name('admin.super.platform.')
    ->group(function (): void {
        Route::get('/', [PlatformConsoleController::class, 'index'])->name('index');
        Route::post('/tenants', [PlatformConsoleController::class, 'registerTenant'])->name('tenants.store');
        Route::post('/licences', [PlatformConsoleController::class, 'issueLicence'])->name('licences.store');
        Route::post('/licences/{licence}/revoke', [PlatformConsoleController::class, 'revokeLicence'])->name('licences.revoke');
    });
