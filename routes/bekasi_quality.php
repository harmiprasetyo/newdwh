<?php

use App\Http\Controllers\NewLplpo\BekasiQualityReviewController;
use Illuminate\Support\Facades\Route;

// Include once from the bottom of routes/web.php, outside any existing prefix.
Route::middleware('auth')
    ->prefix('newlplpo/bekasi/quality')
    ->name('newlplpo.bekasi.quality.')
    ->group(function () {
        Route::get('/', [BekasiQualityReviewController::class, 'index'])->name('index');
        Route::get('/{run}/issues/{issue}', [BekasiQualityReviewController::class, 'show'])
            ->whereNumber(['run', 'issue'])->name('show');
        Route::get('/{run}/issues/{issue}/raw/{member}', [BekasiQualityReviewController::class, 'raw'])
            ->whereNumber(['run', 'issue', 'member'])->name('raw');
        Route::post('/{run}/issues/{issue}/notes', [BekasiQualityReviewController::class, 'store'])
            ->whereNumber(['run', 'issue'])->name('notes.store');
    });
