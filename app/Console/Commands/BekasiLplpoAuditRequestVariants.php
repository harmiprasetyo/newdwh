<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiRequestVariantService;
use Illuminate\Console\Command;
use Throwable;

final class BekasiLplpoAuditRequestVariants extends Command
{
    protected $signature = 'bekasi:lplpo-audit-request-variants
        {--run= : Effective Run ID (not snapshot run ID)}
        {--details : Display all grouped candidate variants}';

    protected $description = 'Read-only classification of request-only LPLPO variants';

    public function handle(BekasiRequestVariantService $service): int
    {
        $run = filter_var($this->option('run'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$run) {
            $this->error('Gunakan --run=ID effective run.');
            return self::FAILURE;
        }

        $this->info('NEW DWH - BEKASI LPLPO REQUEST VARIANT AUDIT');
        try {
            $result = $service->scan($run);
            $this->table(['Parameter', 'Value'], collect($result['summary'])
                ->map(fn ($v, $k) => [$k, $v])->values()->all());
            if ($this->option('details')) {
                $this->table(['Puskesmas', 'Obat', 'ED', 'Pattern', 'Mapping', 'Candidate: Permintaan'],
                    array_map(fn ($g) => [
                        $g['nama_pkm'], $g['nama_obat'], $g['expired_date'] ?? 'NULL',
                        $g['pattern'], $g['mapping_status'],
                        implode(' | ', array_map(fn ($r) => $r['id'] . ': ' . ($r['value'] ?? 'NULL'), $g['requests'])),
                    ], $result['groups']));
            }
            $this->warn('READ ONLY - Tidak memilih nilai permintaan, tidak menutup issue atau menyetujui pelaporan.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }
}
