<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiReportingDashboardService;
use Illuminate\Console\Command;
use Throwable;

final class BekasiLplpoAuditDashboard extends Command
{
    protected $signature = 'bekasi:lplpo-audit-dashboard
        {--run= : Effective run ID}
        {--from= : YYYY-MM-DD}
        {--to= : YYYY-MM-DD}
        {--faskes= : Kode master Kota Bekasi}
        {--details : Tampilkan seluruh cakupan faskes}';

    protected $description = 'Audit read-only cakupan laporan dan preview dashboard Kota Bekasi';

    public function handle(BekasiReportingDashboardService $service): int
    {
        $this->info('NEW DWH - BEKASI LPLPO REPORTING DASHBOARD AUDIT');
        try {
            $run = filter_var($this->option('run'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$run) {
                $this->error('Gunakan --run=ID effective run.');
                return self::FAILURE;
            }
            $filters = validator([
                'from' => $this->option('from'), 'to' => $this->option('to'),
                'faskes' => $this->option('faskes'),
            ], [
                'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
                'faskes' => ['nullable', 'string', 'max:40'],
            ])->validate();
            $d = $service->scan($run, $filters);
            $s = $d['summary'];
            $this->table(['Parameter', 'Value'], collect([
                'effective_run_id' => $run, 'snapshot_run_id' => $d['run']->snapshot_run_id,
                'province' => '32 / Jawa Barat', 'city' => '3275 / Kota Bekasi',
                'from' => $d['filters']['from'], 'to' => $d['filters']['to'],
                'faskes' => $d['filters']['faskes'] ?? 'ALL',
                'effective_structure' => 'PASSED', 'canonical_membership' => $d['stable'] ? 'YES' : 'NO',
                'reporting_status' => $d['run']->reporting_status,
            ] + $s)->map(fn ($v, $k) => [$k, $v ?? '-'])->values()->all());
            $this->table(['Periode', 'Laporan', 'Master valid', 'Kandidat', 'Preview', 'Withheld'],
                array_map(fn ($r) => [$r['month'], $r['reports'], $r['mapped_faskes'], $r['candidates'],
                    $r['preview_items'], $r['withheld_items']], $d['months']));
            if ($this->option('details')) {
                $this->table(['Kode master', 'Faskes', 'Laporan', 'Kandidat', 'Preview', 'Withheld', 'Mapping review', 'Status'],
                    array_map(fn ($r) => [$r['master'] ?? '-', $r['nama_pkm'], $r['reports'], $r['candidates'],
                        $r['preview_items'], $r['withheld_items'], $r['mapping_review'], $r['status']], $d['coverage']));
            }
            $valid = $s['preview_items'] + $s['withheld_items'] === $s['candidates']
                && array_sum(array_column($d['months'], 'reports')) === $s['reports']
                && array_sum(array_column($d['months'], 'candidates')) === $s['candidates']
                && array_sum(array_column($d['coverage'], 'candidates')) === $s['candidates']
                && array_sum(array_column($d['coverage'], 'reports')) === $s['reports'];
            $this->line('DASHBOARD COUNTER VERIFICATION: ' . ($valid ? 'PASSED' : 'FAILED'));
            $this->warn('PREVIEW_ONLY - tidak mengesahkan rekap final.');
            return $valid ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }
}
