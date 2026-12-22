<?php
namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiFaskesMappingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BekasiLplpoMapFaskes extends Command
{
    protected $signature = 'bekasi:lplpo-map-faskes
        {--dry-run : Simulasi tanpa update database}
        {--refresh : Periksa ulang seluruh mapping}';

    protected $description =
        'Mapping fasyankes SIPO Bekasi ke master faskes NewDWH';

    public function handle(
        BekasiFaskesMappingService $service
    ): int {

        $startedAt = microtime(true);

        $dryRun = (bool) $this->option('dry-run');

        $refresh = (bool) $this->option('refresh');

        $this->newLine();

        $this->info(
            '========================================'
        );

        $this->info(
            'BEKASI LPLPO - MASTER FASKES MAPPING'
        );

        $this->info(
            '========================================'
        );

        $this->line(
            'Mode : ' . ($dryRun ? 'DRY RUN' : 'UPDATE')
        );

        $this->line(
            'Scope: ' . ($refresh ? 'ALL' : 'UNMAPPED ONLY')
        );

        try {

            $result = $service->sync(
                $refresh,
                $dryRun
            );

            $this->newLine();

            $this->table(
                [
                    'Kode Sarana',
                    'Nama PKM',
                    'Master Faskes',
                    'Kode Master',
                    'Status',
                ],
                array_map(
                    static fn ($row) => [
                        $row['kode_sarana'],
                        $row['nama_pkm'],
                        $row['master_name'] ?? '-',
                        $row['new_code'] ?? '-',
                        $row['status'],
                    ],
                    $result['details']
                )
            );

            $this->newLine();

            $this->info('MAPPING SUMMARY');

            $this->table(
                ['Parameter', 'Total'],
                [
                    ['Processed', $result['total']],
                    ['Matched', $result['matched']],
                    ['Updated', $result['updated']],
                    ['Would Update', $result['would_update']],
                    ['Unchanged', $result['unchanged']],
                    ['Unmatched', $result['unmatched']],
                    ['Ambiguous', $result['ambiguous']],
                ]
            );

            $duration = round(
                microtime(true) - $startedAt,
                3
            );

            $this->line(
                'Execution duration : '
                . $duration
                . ' seconds'
            );

            if (
                $result['unmatched'] > 0
                || $result['ambiguous'] > 0
            ) {

                $this->warn(
                    'Terdapat fasyankes yang memerlukan review.'
                );
            }

            $this->info(
                $dryRun
                    ? 'SIMULATION COMPLETED'
                    : 'MAPPING COMPLETED'
            );

            return self::SUCCESS;

        } catch (Throwable $e) {

            $this->error('MAPPING FAILED');

            $this->error(
                'Exception : ' . get_class($e)
            );

            if (app()->environment('local') || config('app.debug')) {

                $this->error(
                    'Message : ' . $e->getMessage()
                );

                $this->line(
                    'File : ' . $e->getFile()
                );

                $this->line(
                    'Line : ' . $e->getLine()
                );

                if ($this->output->isVeryVerbose()) {

                    $this->line(
                        $e->getTraceAsString()
                    );
                }
            }

            Log::error(
                'Bekasi LPLPO faskes mapping failed',
                [
                    'exception_class' => get_class($e),
                    'dry_run' => $dryRun,
                    'refresh' => $refresh,
                ]
            );

            return self::FAILURE;
        }
    }
}
