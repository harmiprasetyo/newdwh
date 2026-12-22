<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiSnapshotAuditService;
use Illuminate\Console\Command;
use Throwable;

class BekasiLplpoSnapshotAudit extends Command
{
    protected $signature = 'bekasi:lplpo-snapshot-audit
        {--run= : ID snapshot yang diperiksa}
        {--compare= : ID snapshot pembanding sebelumnya, scope dan limit harus sama}
        {--scope= : Filter scope pada daftar snapshot}';

    protected $description = 'Audit snapshot SIPO Bekasi tanpa mengubah data';

    public function handle(BekasiSnapshotAuditService $service): int
    {
        try {
            $this->info('NEW DWH - BEKASI LPLPO SNAPSHOT AUDIT');
            $runId = $this->option('run');
            $compare = $this->option('compare');

            if ($runId === null) {
                if ($compare !== null) {
                    $this->error('--compare memerlukan --run.');
                    return self::FAILURE;
                }
                $this->table(
                    ['Run', 'Scope', 'Status', 'Limit', 'Next Page', 'Rows', 'Started', 'Finished'],
                    array_map('array_values', $service->recent($this->option('scope')))
                );
                return self::SUCCESS;
            }

            if (!ctype_digit((string) $runId) || (int) $runId < 1
                || ($compare !== null && (!ctype_digit((string) $compare) || (int) $compare < 1))) {
                $this->error('Run ID dan compare ID harus integer positif.');
                return self::FAILURE;
            }

            $result = $service->inspect((int) $runId);
            $issues = $result['violations'];
            unset($result['violations']);
            $this->show($result);
            foreach ($issues as $issue) {
                $this->error($issue);
            }
            if ($issues !== []) {
                return self::FAILURE;
            }

            if ($compare !== null) {
                $this->info('SNAPSHOT MEMBERSHIP COMPARISON');
                $this->show($service->compare((int) $compare, (int) $runId));
            }

            $this->warn('Audit struktur capture, bukan persetujuan dataset laporan.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }

    private function show(array $data): void
    {
        $this->table(['Parameter', 'Value'], array_map(
            fn ($key, $value) => [$key, $value],
            array_keys($data), array_values($data)
        ));
    }
}
