<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiFaskesRebuildService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class BekasiLplpoRebuild extends Command
{
    protected $signature = 'bekasi:lplpo-rebuild
        {--dry-run : Audit tanpa mengubah database}
        {--execute : Rekonstruksi setelah backup dan migration}
        {--verify : Verifikasi relasi hasil rekonstruksi}';

    protected $description = 'Rekonstruksi identitas faskes Bekasi berdasarkan raw SIPO';

    public function handle(BekasiFaskesRebuildService $service): int
    {
        $modes = (int) $this->option('dry-run') + (int) $this->option('execute') + (int) $this->option('verify');
        if ($modes !== 1) {
            $this->error('Pilih tepat satu opsi: --dry-run, --execute, atau --verify.');
            return self::FAILURE;
        }

        $lock = Cache::lock('bekasi-lplpo-import-global', 86400);
        $acquired = false;
        $start = microtime(true);

        try {
            $acquired = $lock->get();
            if (!$acquired) {
                $this->error('Import atau rebuild masih berjalan. Tunggu sampai selesai.');
                return self::FAILURE;
            }

            $this->info('NEW DWH - BEKASI FASKES IDENTITY REBUILD');
            if ($this->option('dry-run')) {
                $this->showSummary($service->inspect());
                $this->info('DRY RUN COMPLETED - database tidak diubah.');
            } elseif ($this->option('verify')) {
                $this->showSummary($service->verify());
                $this->info('VERIFY PASSED - identitas dan relasi konsisten.');
            } else {
                if (!app()->isDownForMaintenance()) {
                    $this->error('Jalankan php artisan down dan hentikan scheduler/worker terlebih dahulu.');
                    return self::FAILURE;
                }
                $result = $service->rebuild();
                $this->line('BEFORE');
                $this->showSummary($result['before']);
                $this->line('AFTER');
                $this->showSummary($result['after']);
                $mapping = $result['mapping'];
                unset($mapping['details']);
                $this->table(['Mapping', 'Total'], array_map(
                    fn ($key, $value) => [$key, $value],
                    array_keys($mapping), array_values($mapping)
                ));
                $this->info('REBUILD COMMITTED - RAW, ITEMS, STOCKS, masters dan sync history tidak berubah.');
            }

            $this->line('Duration: ' . round(microtime(true) - $start, 3) . ' sec');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    private function showSummary(array $summary): void
    {
        $review = $summary['review'];
        unset($summary['review']);
        $this->table(['Parameter', 'Total'], array_map(
            fn ($key, $value) => [$key, $value],
            array_keys($summary), array_values($summary)
        ));
        if ($review !== []) {
            $this->table(['Kode Sarana', 'Nama PKM', 'Status'], $review);
        }
    }
}
