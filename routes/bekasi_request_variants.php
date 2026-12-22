<?php

use App\Http\Controllers\NewLplpo\BekasiRequestVariantController;
use Illuminate\Support\Facades\Route;

// Include once in routes/web.php, outside existing route groups.
Route::middleware('auth')->get(
    '/newlplpo/bekasi/quality/request-variants',
    [BekasiRequestVariantController::class, 'index']
)->name('newlplpo.bekasi.quality.request-variants');
