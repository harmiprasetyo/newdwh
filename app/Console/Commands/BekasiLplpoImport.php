<?php
namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class BekasiLplpoImport extends Command
{
    /*
    |--------------------------------------------------------------------------
    | Command Configuration
    |--------------------------------------------------------------------------
    */

    protected $signature = 'bekasi:lplpo-import
                            {--from= : Tanggal awal import (Y-m-d)}
                            {--to= : Tanggal akhir import (Y-m-d)}
                            {--pages= : Maksimal halaman per eksekusi}
                            {--restart : Mulai ulang pagination}
                            {--file= : Import dari file JSON lokal}';

    protected $description = 'Import SIPO Bekasi ke database lokal';

    private const LOCK_NAME = 'bekasi-lplpo-import-global';

    private const LOCK_DURATION = 86400;


    /*
    |--------------------------------------------------------------------------
    | Main Command Handler
    |--------------------------------------------------------------------------
    */

    public function handle(BekasiImportService $service): int
    {
        $startedAt = microtime(true);

        $lock = null;
        $lockAcquired = false;

        try {

            $this->showHeader();

            /*
            |--------------------------------------------------------------------------
            | 01. Acquire Synchronization Lock
            |--------------------------------------------------------------------------
            */

            $lock = Cache::lock(
                self::LOCK_NAME,
                self::LOCK_DURATION
            );

            $lockAcquired = $lock->get();

            if (!$lockAcquired) {

                $this->warn(
                    'Import sedang berjalan pada proses lain.'
                );

                return self::SUCCESS;
            }

            $this->info('[01] Synchronization lock acquired');

            \App\Services\NewLplpo\BekasiFaskesIdentity::assertReady();


            /*
            |--------------------------------------------------------------------------
            | 02. Resolve Import Period
            |--------------------------------------------------------------------------
            */

            $pending = $this->getPendingState();

            [$start, $end] = $this->resolvePeriod($pending);

            $this->validatePeriod($start, $end);

            $this->info('[02] Import period validated');

            $this->line('     Start date : ' . $start);
            $this->line('     End date   : ' . $end);


            /*
            |--------------------------------------------------------------------------
            | 03. Import From Local Fixture
            |--------------------------------------------------------------------------
            */

            if ($file = $this->option('file')) {

                $this->info('[03] Running fixture import');

                $this->importFixture(
                    $service,
                    $file,
                    $start,
                    $end
                );

                $this->syncMasterFaskes();
                $this->showDatabaseSummary();
                $this->showDuration($startedAt);

                return self::SUCCESS;
            }


            /*
            |--------------------------------------------------------------------------
            | 04. Resolve API Import Configuration
            |--------------------------------------------------------------------------
            */

            $daily = config('bekasi_lplpo.mode') === 'production';

            $restart = $this->shouldRestart(
                $daily,
                $pending
            );

            $pages = $this->resolvePageLimit($daily);

            $this->showImportConfiguration(
                $start,
                $end,
                $pages,
                $restart,
                $daily
            );


            /*
            |--------------------------------------------------------------------------
            | 05. Display Synchronization State Before Import
            |--------------------------------------------------------------------------
            */

            $this->info('[04] Synchronization state before import');

            $this->showSyncState($start, $end);


            /*
            |--------------------------------------------------------------------------
            | 06. Execute API Import
            |--------------------------------------------------------------------------
            */

            $this->info('[05] Running SIPO Bekasi API import...');

            $service->run(
                $start,
                $end,
                $pages,
                $restart
            );


            /*
            |--------------------------------------------------------------------------
            | 07. Display Synchronization State After Import
            |--------------------------------------------------------------------------
            */

            $this->info('[06] Synchronization state after import');

            $this->showSyncState($start, $end);

            $this->syncMasterFaskes();
            $this->showDatabaseSummary();


            /*
            |--------------------------------------------------------------------------
            | 08. Import Completed
            |--------------------------------------------------------------------------
            */

            $this->newLine();

            $this->info('========================================');
            $this->info('BEKASI LPLPO IMPORT BATCH SUCCESS');
            $this->info('========================================');

            $this->line(
                'Period : ' . $start . ' s/d ' . $end
            );

            $this->showDuration($startedAt);

            return self::SUCCESS;

        } catch (Throwable $e) {

            $this->handleImportException($e);

            $this->showDuration($startedAt);

            return self::FAILURE;

        } finally {

            /*
            |--------------------------------------------------------------------------
            | Release Synchronization Lock
            |--------------------------------------------------------------------------
            */

            if ($lockAcquired && $lock !== null) {

                $lock->release();

                $this->line(
                    '[LOCK] Synchronization lock released'
                );
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Synchronization State
    |--------------------------------------------------------------------------
    */

    private function getPendingState(): ?object
    {
        return DB::table('bekasi_lplpo_sync_states')
            ->whereNull('completed_at')
            ->orderBy('id')
            ->first();
    }


    private function getSyncState(
        string $start,
        string $end
    ): ?object {

        $scope = $start . ':' . $end;

        return DB::table('bekasi_lplpo_sync_states')
            ->where('scope', $scope)
            ->first();
    }


    /*
    |--------------------------------------------------------------------------
    | Resolve Import Period
    |--------------------------------------------------------------------------
    */

    private function resolvePeriod(?object $pending): array
    {
        $lookbackDays = (int) config(
            'bekasi_lplpo.lookback_days',
            35
        );

        /*
        | Priority:
        | 1. Command option
        | 2. Pending synchronization
        | 3. Initial configuration
        | 4. Rolling synchronization
        */

        $start = $this->option('from')
            ?? $pending?->start_date
            ?? config('bekasi_lplpo.start_date')
            ?? now()->subDays($lookbackDays)->toDateString();

        $end = $this->option('to')
            ?? $pending?->end_date
            ?? now()->toDateString();


        /*
        | Use rolling synchronization when the initial
        | synchronization has already been completed.
        */

        $hasExplicitPeriod =
            $this->option('from') !== null
            || $this->option('to') !== null;

        if (!$hasExplicitPeriod && !$pending) {

            $hasCompletedSync = DB::table(
                'bekasi_lplpo_sync_states'
            )
                ->whereNotNull('completed_at')
                ->exists();

            if ($hasCompletedSync) {

                $start = now()
                    ->subDays($lookbackDays)
                    ->toDateString();
            }
        }

        return [$start, $end];
    }


    /*
    |--------------------------------------------------------------------------
    | Validate Import Period
    |--------------------------------------------------------------------------
    */

    private function validatePeriod(
        string $start,
        string $end
    ): void {

        Validator::make(
            [
                'from' => $start,
                'to'   => $end,
            ],
            [
                'from' => [
                    'required',
                    'date_format:Y-m-d',
                ],
                'to' => [
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:from',
                ],
            ]
        )->validate();
    }


    /*
    |--------------------------------------------------------------------------
    | Resolve Pagination Configuration
    |--------------------------------------------------------------------------
    */

    private function resolvePageLimit(bool $daily): int
    {
        $defaultPages = $daily
            ? config('bekasi_lplpo.max_pages', 10000)
            : config('bekasi_lplpo.pages_per_run', 5);

        return max(
            1,
            (int) (
                $this->option('pages')
                ?? $defaultPages
            )
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Resolve Restart Configuration
    |--------------------------------------------------------------------------
    */

    private function shouldRestart(
        bool $daily,
        ?object $pending
    ): bool {

        if ($this->option('restart')) {
            return true;
        }

        return $daily
            && !$pending
            && !$this->option('from')
            && !$this->option('to');
    }


    /*
    |--------------------------------------------------------------------------
    | Import Local JSON Fixture
    |--------------------------------------------------------------------------
    */

    private function importFixture(
        BekasiImportService $service,
        string $file,
        string $start,
        string $end
    ): void {

        $this->line('     File : ' . $file);

        if (!is_file($file)) {

            throw new RuntimeException(
                'File fixture tidak ditemukan: ' . $file
            );
        }

        if (!is_readable($file)) {

            throw new RuntimeException(
                'File fixture tidak dapat dibaca: ' . $file
            );
        }

        $contents = file_get_contents($file);

        if ($contents === false) {

            throw new RuntimeException(
                'Gagal membaca file fixture.'
            );
        }

        $payload = json_decode(
            $contents,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($payload)) {

            throw new RuntimeException(
                'Payload fixture bukan array JSON.'
            );
        }

        $rows = $payload['data'] ?? $payload;

        if (!is_array($rows)) {

            throw new RuntimeException(
                'Struktur data fixture tidak valid.'
            );
        }

        $totalRows = count($rows);

        $this->line('     Total rows : ' . $totalRows);

        $processed = 0;

        DB::transaction(function () use (
            $rows,
            $service,
            $start,
            $end,
            &$processed
        ) {

            foreach ($rows as $index => $row) {

                if (!is_array($row)) {

                    throw new RuntimeException(
                        'Format record tidak valid pada index '
                        . $index
                    );
                }

                $service->importRow(
                    $row,
                    $start,
                    $end
                );

                $processed++;
            }
        });

        $this->info('Fixture import selesai.');

        $this->line('Rows processed : ' . $processed);
    }


    /*
    |--------------------------------------------------------------------------
    | Synchronize Master Faskes After Successful Import
    |--------------------------------------------------------------------------
    */

    private function syncMasterFaskes(): void
    {
        $this->newLine();
        $this->info('[MAPPING] Synchronizing master faskes...');

        try {
            $exitCode = $this->call('bekasi:lplpo-map-faskes');

            if ($exitCode !== self::SUCCESS) {
                $this->warn('[MAPPING] Failed; imported data remains saved.');
            }
        } catch (Throwable $e) {
            $this->warn('[MAPPING] Failed; imported data remains saved.');

            if (app()->environment('local') || config('app.debug')) {
                $this->warn($e->getMessage());
            }

            try {
                Log::warning('Bekasi LPLPO automatic mapping failed', [
                    'exception_class' => get_class($e),
                ]);
            } catch (Throwable $loggingException) {
                $this->warn('[MAPPING] Unable to write warning log.');
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Display Command Header
    |--------------------------------------------------------------------------
    */

    private function showHeader(): void
    {
        $this->newLine();

        $this->info('========================================');
        $this->info('NEW DWH - BEKASI LPLPO IMPORT');
        $this->info('========================================');

        $this->line(
            'Execution time : ' . now()->toDateTimeString()
        );

        $this->line(
            'Environment    : ' . app()->environment()
        );

        $this->line(
            'Mode           : '
            . config('bekasi_lplpo.mode', 'development')
        );

        $this->newLine();
    }


    /*
    |--------------------------------------------------------------------------
    | Display Import Configuration
    |--------------------------------------------------------------------------
    */

    private function showImportConfiguration(
        string $start,
        string $end,
        int $pages,
        bool $restart,
        bool $daily
    ): void {

        $this->info('[03] Import configuration');

        $this->table(
            ['Parameter', 'Value'],
            [
                ['Mode', $daily ? 'PRODUCTION' : 'DEVELOPMENT'],
                ['Start Date', $start],
                ['End Date', $end],
                ['Scope', $start . ':' . $end],
                ['Limit', config('bekasi_lplpo.limit', 100)],
                ['Max Pages', $pages],
                ['Restart', $restart ? 'YES' : 'NO'],
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Display Synchronization State
    |--------------------------------------------------------------------------
    */

    private function showSyncState(
        string $start,
        string $end
    ): void {

        $state = $this->getSyncState(
            $start,
            $end
        );

        if (!$state) {

            $this->line(
                'Synchronization state belum tersedia.'
            );

            return;
        }

        $status = $state->completed_at
            ? 'COMPLETED'
            : 'IN PROGRESS';

        $this->table(
            ['Parameter', 'Value'],
            [
                ['Scope', $state->scope],
                ['Start Date', $state->start_date],
                ['End Date', $state->end_date],
                ['Next Page', $state->next_page],
                ['Status', $status],
                ['Completed At', $state->completed_at ?? '-'],
                ['Updated At', $state->updated_at ?? '-'],
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Display Database Summary
    |--------------------------------------------------------------------------
    */

    private function showDatabaseSummary(): void
    {
        $tables = [
            'Fasyankes'         => 'bekasi_lplpo_faskes',
            'Satuan'            => 'bekasi_lplpo_satuan',
            'Obat'              => 'bekasi_lplpo_obat',
            'Sumber Persediaan' => 'bekasi_lplpo_sources',
            'Laporan'           => 'bekasi_lplpo_reports',
            'Raw Data'          => 'bekasi_lplpo_raw',
            'Detail Item'       => 'bekasi_lplpo_items',
            'Detail Stok'       => 'bekasi_lplpo_stocks',
        ];

        $summary = [];

        foreach ($tables as $label => $table) {

            $summary[] = [
                $label,
                number_format(
                    DB::table($table)->count(),
                    0,
                    ',',
                    '.'
                ),
            ];
        }

        $this->newLine();

        $this->info('DATABASE SUMMARY');

        $this->table(
            ['Table', 'Total Records'],
            $summary
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Exception Handling
    |--------------------------------------------------------------------------
    */

    private function handleImportException(Throwable $e): void
    {
        $showDetails = app()->environment('local')
            || (bool) config('app.debug');

        $this->newLine();

        $this->error('========================================');
        $this->error('BEKASI LPLPO IMPORT FAILED');
        $this->error('========================================');

        $exception = $e;
        $level = 0;

        while ($exception !== null) {

            if ($level > 0) {

                $this->newLine();

                $this->warn(
                    'PREVIOUS EXCEPTION #' . $level
                );
            }

            $this->error(
                'Exception : ' . get_class($exception)
            );

            if ($showDetails) {

                $this->error(
                    'Message   : ' . $exception->getMessage()
                );

                $this->error(
                    'File      : ' . $exception->getFile()
                );

                $this->error(
                    'Line      : ' . $exception->getLine()
                );
            }

            $exception = $exception->getPrevious();

            $level++;
        }


        /*
        |--------------------------------------------------------------------------
        | Stack Trace - Verbose Mode
        |--------------------------------------------------------------------------
        */

        if ($showDetails && $this->output->isVeryVerbose()) {

            $this->newLine();

            $this->warn('STACK TRACE');

            $this->line($e->getTraceAsString());
        }


        /*
        |--------------------------------------------------------------------------
        | Write Dedicated Error Log
        |--------------------------------------------------------------------------
        */

        $context = [
            'exception' => get_class($e),
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'from'      => $this->option('from'),
            'to'        => $this->option('to'),
            'pages'     => $this->option('pages'),
            'restart'   => $this->option('restart'),
            'mode'      => config('bekasi_lplpo.mode'),
        ];

        if ($showDetails) {

            $context['message'] = $e->getMessage();
            $context['trace'] = $e->getTraceAsString();

            $context['previous_exceptions'] = [];

            $previous = $e->getPrevious();

            while ($previous !== null) {

                $context['previous_exceptions'][] = [
                    'exception' => get_class($previous),
                    'message'   => $previous->getMessage(),
                    'file'      => $previous->getFile(),
                    'line'      => $previous->getLine(),
                ];

                $previous = $previous->getPrevious();
            }
        }

        try {

            Log::build([
                'driver' => 'single',
                'path'   => storage_path(
                    'logs/bekasi-lplpo-error.log'
                ),
                'level'  => 'debug',
            ])->error(
                'Bekasi LPLPO import failed',
                $context
            );

        } catch (Throwable $loggingException) {

            $this->warn(
                'Gagal menulis dedicated error log.'
            );
        }

        $this->newLine();

        $this->warn(
            'Error log: storage/logs/bekasi-lplpo-error.log'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Display Execution Duration
    |--------------------------------------------------------------------------
    */

    private function showDuration(float $startedAt): void
    {
        $duration = microtime(true) - $startedAt;

        $this->line(
            'Execution duration : '
            . number_format($duration, 3)
            . ' seconds'
        );

        $this->newLine();
    }
}
