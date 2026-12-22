<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiEffectiveService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class BekasiLplpoBuildEffective extends Command
{
    protected $signature = 'bekasi:lplpo-build-effective
        {--run= : Snapshot target yang sudah CAPTURED}
        {--compare= : Snapshot pembanding yang lebih awal}
        {--dry-run : Simulasi tanpa menulis database}
        {--execute : Simpan kandidat dalam transaksi database}';

    protected $description = 'Bangun kandidat effective LPLPO Bekasi dari dua snapshot lengkap';

    public function handle(BekasiEffectiveService $service): int
    {
        $run = filter_var($this->option('run'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $compare = filter_var($this->option('compare'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $execute = (bool) $this->option('execute');
        if (!$run || !$compare || $execute === (bool) $this->option('dry-run')) {
            $this->error('Berikan --run=ID --compare=ID dan tepat satu dari --dry-run atau --execute.');
            return self::FAILURE;
        }

        $this->info('NEW DWH - BEKASI LPLPO EFFECTIVE DATA BUILD');
        $this->line('Mode: ' . ($execute ? 'EXECUTE' : 'DRY RUN'));
        $lock = Cache::lock('bekasi-lplpo-import-global', 86400);
        if (!$lock->get()) {
            $this->warn('Import/rebuild sedang berjalan. Tunggu selesai, jangan hapus lock secara paksa.');
            return self::FAILURE;
        }

        $started = microtime(true);
        try {
            $result = $service->build((int) $run, (int) $compare, $execute);
            $this->table(['Parameter', 'Value'], collect($result['summary'])
                ->map(fn ($v, $k) => [$k, $v])->values()->all());
            $this->info('Result: ' . $result['result']);
            if ($result['effective_run_id'] !== null) {
                $this->line('Effective Run ID: ' . $result['effective_run_id']);
            }
            $this->warn('NOT_APPROVED - kandidat belum boleh menjadi sumber rekap stok final.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        } finally {
            $lock->release();
            $this->line('Duration: ' . number_format(microtime(true) - $started, 3) . ' sec');
            $this->line('[LOCK] Released');
        }
    }
}
