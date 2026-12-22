<?php

use App\Http\Controllers\NewLplpo\BekasiRequestDecisionController;
use Illuminate\Support\Facades\Route;

// Include once in routes/web.php, outside existing route groups.
Route::middleware('auth')
    ->prefix('newlplpo/bekasi/quality/request-decisions')
    ->name('newlplpo.bekasi.quality.request-decisions.')
    ->group(function () {
        Route::get('/', [BekasiRequestDecisionController::class, 'index'])->name('index');
        Route::get('/{run}/{hash}', [BekasiRequestDecisionController::class, 'show'])
            ->whereNumber('run')->where('hash', '[a-f0-9]{64}')->name('show');
        Route::post('/{run}/{hash}', [BekasiRequestDecisionController::class, 'store'])
            ->whereNumber('run')->where('hash', '[a-f0-9]{64}')->name('store');
    });
