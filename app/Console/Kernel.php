<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('fhir:import')->everyMinute()
        ->withoutOverlapping()->appendOutputTo(storage_path('logs/fhir-import.log'));

        $schedule->command('fhir:import-updated')
    ->everyMinute()
    ->withoutOverlapping(10);


    /*
|--------------------------------------------------------------------------
| Bekasi LPLPO Synchronization
|--------------------------------------------------------------------------
|
| Development : Setiap 1 menit
| Production  : Setiap hari pukul 01:00 WIB
|
*/

if (config('bekasi_lplpo.enabled')) {

    $bekasiLplpoSchedule = $schedule
        ->command('bekasi:lplpo-import')
        ->withoutOverlapping(1440)
        ->appendOutputTo(
            storage_path('logs/bekasi-lplpo-import.log')
        );

    if (config('bekasi_lplpo.mode') === 'production') {

        $bekasiLplpoSchedule
            ->dailyAt('01:00')
            ->timezone('Asia/Jakarta');

    } else {

        $bekasiLplpoSchedule->everyMinute();

    }
}

    }


    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
