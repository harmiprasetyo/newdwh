<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Console\Scheduling\Schedule;


/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


/*
|--------------------------------------------------------------------------
| Bekasi LPLPO Synchronization
|--------------------------------------------------------------------------
|
| Development : Every minute
| Production  : Every day at 01:00 WIB
|
*/

if (config('bekasi_lplpo.enabled')) {

    $bekasiLplpoSchedule = app(Schedule::class)->command(
        'bekasi:lplpo-import'
    )->withoutOverlapping(1440);

    if (config('bekasi_lplpo.mode') === 'production') {

        $bekasiLplpoSchedule
            ->dailyAt('01:00')
            ->timezone('Asia/Jakarta');

    } else {

        $bekasiLplpoSchedule->everyMinute();

    }
}
