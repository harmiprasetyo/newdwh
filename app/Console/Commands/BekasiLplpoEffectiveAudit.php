<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiEffectiveAuditService;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class BekasiLplpoEffectiveAudit extends Command
{
    protected $signature = 'bekasi:lplpo-effective-audit
        {--effective= : ID effective run}
        {--issues : Tampilkan daftar issue}
        {--type= : Filter kode issue, gunakan bersama --issues}
        {--item= : Detail kandidat dan lineage}
        {--limit=25 : Maksimal baris output (1-500)}';

    protected $description = 'Audit read-only kandidat effective LPLPO Bekasi dan lineage raw';

    public function handle(BekasiEffectiveAuditService $service): int
    {
        $this->info('NEW DWH - BEKASI LPLPO EFFECTIVE AUDIT');
        try {
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
            if (!$limit) {
                throw new RuntimeException('--limit harus 1-500.');
            }
            if ($this->option('type') !== null && !$this->option('issues')) {
                throw new RuntimeException('--type memerlukan --issues.');
            }
            if ($this->option('effective') === null) {
                if ($this->option('issues') || $this->option('item') !== null) {
                    throw new RuntimeException('--issues dan --item memerlukan --effective=ID.');
                }
                $this->table(['ID', 'Target', 'Compare', 'Scope', 'Status', 'Occurrences', 'Candidates', 'Review', 'Reporting', 'Built'],
                    $service->recent($limit));
                return self::SUCCESS;
            }
            $id = filter_var($this->option('effective'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new RuntimeException('--effective harus ID positif.');
            }
            $result = $service->verify($id);
            $this->table(['Parameter', 'Value'], collect($result)->map(fn ($v, $k) => [$k, $v])->values()->all());

            if ($this->option('issues')) {
                $this->table(['Issue', 'Item', 'Type', 'Severity', 'PKM', 'Obat', 'Status'],
                    $service->issues($id, $limit, $this->option('type')));
            }
            if ($this->option('item') !== null) {
                $itemId = filter_var($this->option('item'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$itemId) {
                    throw new RuntimeException('--item harus ID positif.');
                }
                $detail = $service->item($id, $itemId, $limit);
                $this->table(['Field', 'Value'], collect($detail['item'])
                    ->map(fn ($v, $k) => [$k, $v ?? '-'])->values()->all());
                $this->table(['Observation', 'Page', 'Position', 'Raw', 'Kode Sarana', 'Nama PKM', 'Master', 'Mapping'],
                    $detail['members']);
            }
            $this->warn('Verifikasi struktur saja; tidak mengesahkan dataset untuk pelaporan.');
            return $result['verification'] === 'PASSED' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }
}
