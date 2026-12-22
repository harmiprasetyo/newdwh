<?php

use App\Http\Controllers\NewLplpo\BekasiEssentialStockController;
use App\Http\Middleware\BekasiEssentialDinkesOnly;
use Illuminate\Support\Facades\Route;

// Include once in routes/web.php (outside other prefix groups).
Route::middleware(['auth', BekasiEssentialDinkesOnly::class])
    ->prefix('newlplpo/bekasi/stok-esensial')
    ->name('newlplpo.bekasi.stok-esensial.')
    ->controller(BekasiEssentialStockController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/duplikasi', 'duplicate')->name('duplicate');
        Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

// Heatmap is read-only and uses reporting access, outside the master-edit group.
require_once __DIR__ . '/bekasi_lplpo_heatmap.php';
