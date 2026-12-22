<?php

use App\Http\Controllers\NewLplpo\BekasiEssentialHeatmapController;
use Illuminate\Support\Facades\Route;

// The controller applies the existing reporting access policy (groups 1,2,3,5).
Route::middleware('auth')
    ->prefix('newlplpo/bekasi/heatmap-obat-esensial')
    ->name('newlplpo.bekasi.heatmap.')
    ->controller(BekasiEssentialHeatmapController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
    });
