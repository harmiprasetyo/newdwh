<?php

use App\Http\Controllers\NewLplpo\BekasiPharmacyController;
use App\Http\Controllers\NewLplpo\BekasiReportingDashboardController;
use App\Http\Controllers\NewLplpo\BekasiStructureAuditController;
use App\Http\Middleware\BekasiReportingLegacyAdmin;
use Illuminate\Support\Facades\Route;

// Included once by routes/web.php, outside existing route groups.
Route::middleware('auth')
    ->prefix('newlplpo/bekasi/dashboard')
    ->name('newlplpo.bekasi.dashboard.')
    ->group(function () {
        Route::get('/', [BekasiPharmacyController::class, 'index'])->name('index');
        Route::get('/monthly', [BekasiPharmacyController::class, 'monthly'])->name('monthly');
        Route::get('/monthly/export', [BekasiPharmacyController::class, 'export'])->name('monthly.export');
        Route::get('/monthly/excel', [BekasiPharmacyController::class, 'excel'])->name('monthly.excel');
        Route::get('/monthly/print', [BekasiPharmacyController::class, 'print'])->name('monthly.print');

        Route::middleware(BekasiReportingLegacyAdmin::class)->group(function () {
            // Previous technical dashboard and raw preview export are admin only.
            Route::get('/technical', [BekasiReportingDashboardController::class, 'index'])->name('technical');
            Route::get('/export-preview', [BekasiReportingDashboardController::class, 'export'])->name('export');
        });
    });

Route::middleware(['auth', BekasiReportingLegacyAdmin::class])->get(
    'newlplpo/bekasi/structure-audit',
    [BekasiStructureAuditController::class, 'index']
)->name('newlplpo.bekasi.structure-audit.index');
