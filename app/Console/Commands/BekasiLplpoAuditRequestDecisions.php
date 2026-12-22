<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiRequestDecisionService;
use Illuminate\Console\Command;
use Throwable;

final class BekasiLplpoAuditRequestDecisions extends Command
{
    protected $signature = 'bekasi:lplpo-audit-request-decisions {--run= : Effective run ID} {--details : Tampilkan status per kelompok}';
    protected $description = 'Audit keputusan manual variasi permintaan LPLPO Bekasi (read-only)';

    public function handle(BekasiRequestDecisionService $service): int
    {
        $id = filter_var($this->option('run'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->error('Sertakan --run=<effective run ID>.');
            return self::FAILURE;
        }
        $this->info('NEW DWH - BEKASI LPLPO REQUEST DECISION AUDIT');

        try {
            $audit = $service->audit($id);
            $this->table(['Parameter', 'Value'], collect($audit['summary'])
                ->map(fn ($value, $key) => [$key, $value])->values()->all());
            if ($this->option('details')) {
                $this->table(['Puskesmas', 'Obat', 'Status', 'Item terpilih', 'Permintaan', 'Blocker'], $audit['rows']);
            }
            $this->warn('Audit keputusan saja. Bukan persetujuan rekap stok final.');
            return $audit['summary']['verification'] === 'PASSED' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }
}
