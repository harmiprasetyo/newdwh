<?php

use App\Http\Controllers\NewLplpo\BekasiAliasDuplicateController;
use Illuminate\Support\Facades\Route;

// Register exactly once from routes/web.php, outside existing route groups.
Route::middleware('auth')
    ->prefix('newlplpo/bekasi/quality/alias-duplicates')
    ->name('newlplpo.bekasi.quality.alias-duplicates.')
    ->group(function () {
        Route::get('/', [BekasiAliasDuplicateController::class, 'index'])->name('index');
        Route::get('/{run}/{item}', [BekasiAliasDuplicateController::class, 'show'])
            ->whereNumber(['run', 'item'])->name('show');
    });
