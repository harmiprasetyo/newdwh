<?php

namespace App\Console\Commands;

use App\Services\NewLplpo\BekasiAliasDuplicateService;
use Illuminate\Console\Command;
use Throwable;
use RuntimeException;

final class BekasiLplpoAuditAliasDuplicates extends Command
{
    protected $signature = 'bekasi:lplpo-audit-alias-duplicates
        {--run= : Effective run ID}
        {--details : Tampilkan kandidat alias}
        {--item= : Detail satu kandidat alias dan simulasi}
        {--limit=50 : Batas tampilan 1-500 (bukan batas perhitungan)}';

    protected $description = 'Audit read-only alias duplicate, source identity, raw dan observasi LPLPO Bekasi';

    public function handle(BekasiAliasDuplicateService $service): int
    {
        $this->info('NEW DWH - BEKASI LPLPO ALIAS DUPLICATE AUDIT');
        try {
            $id = filter_var($this->option('run'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
            if (!$id || !$limit) {
                throw new RuntimeException('Gunakan --run=ID dan --limit=1-500.');
            }

            if ($this->option('item') !== null) {
                $item = filter_var($this->option('item'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$item || $this->option('details')) {
                    throw new RuntimeException('--item harus ID valid dan tidak digabung dengan --details.');
                }
                $r = $service->scan($id, $item)['detail'];
                $this->table(['Parameter', 'Value'], [
                    ['Item', $r['item_id']], ['Issue', $r['issue_id']],
                    ['Puskesmas', $r['nama_pkm']], ['Master', $r['master']],
                    ['Obat', $r['nama_obat'] . ' / ' . $r['satuan']], ['No LPLPO', $r['nomor_lplpo']],
                    ['ED', $r['expired_date'] ?? 'NULL'], ['Klasifikasi', $r['classification']],
                    ['Flags', implode(', ', $r['flags'])], ['Source identities', $r['source_count']],
                    ['Distinct raw', $r['raw_count']], ['Occurrences', $r['occurrences']],
                    ['Compare occurrences', $r['compare_occurrences']],
                    ['Changed non-alias fields', implode(', ', $r['changed_fields']) ?: '-'],
                    ['Integrity errors', implode(', ', $r['integrity_errors']) ?: '-'],
                    ['Review reasons', implode(', ', $r['review_reasons']) ?: '-'],
                ]);
                $this->table(['Source ID', 'Sarana', 'Master build', 'Master kini', 'Raw IDs', 'Occurrences'],
                    array_map(fn ($s) => [
                        $s['id'], $s['code'], $s['master_at_build'] ?? 'NULL',
                        $s['current_master'] ?? 'NULL', implode(', ', $s['raw_ids']), $s['occurrences'],
                    ], array_slice($r['sources'], 0, $limit)));
                $this->table(['Raw ID', 'Source', 'Nama sarana raw', 'Halaman:posisi pertama', 'Occurrences'],
                    array_map(fn ($raw) => [
                        $raw['raw_id'], $raw['code'], $raw['source_name'] ?? '-',
                        $raw['page'] . ':' . $raw['position'], $raw['occurrences'],
                    ], array_slice($r['raws'], 0, $limit)));
                if ($r['simulation'] !== null) {
                    $this->line('SIMULASI ARITMETIKA PER ITEM (' . $r['satuan'] . '); bukan rekap stok hasil resolusi.');
                    $this->table(['Field', 'Candidate x1', 'Distinct raw xN', 'Selisih raw', 'Observation xN', 'Selisih obs'],
                        collect($r['simulation'])->map(fn ($v, $k) => [
                            $k, $v['candidate'] ?? 'NULL', $v['raw_sum'] ?? 'NULL',
                            $v['raw_difference'] ?? 'NULL', $v['observation_sum'] ?? 'NULL', $v['observation_difference'] ?? 'NULL',
                        ])->values()->all());
                }
                $this->warn('READ_ONLY; tidak ada pemilihan atau persetujuan pelaporan.');
                return $r['integrity_errors'] === [] ? self::SUCCESS : self::FAILURE;
            }

            $data = $service->scan($id);
            $this->table(['Parameter', 'Value'], collect($data['summary'])->map(fn ($v, $k) => [$k, $v])->values()->all());
            $this->line('SOURCE CODE SETS PER MASTER (top ' . $limit . ' dari ' . count($data['code_sets']) . ')');
            $this->table(['Master', 'Puskesmas', 'Kode sarana', 'Candidates', 'Raw', 'Obs', 'Cross code only', 'Review'],
                array_map(fn ($g) => [
                    $g['master'], $g['nama_pkm'], implode(' | ', $g['codes']), $g['candidates'],
                    $g['raw'], $g['occurrences'], $g['cross_code_only'], $g['review'],
                ], array_slice($data['code_sets'], 0, $limit)));
            $this->line('CO-FLAGS (dapat overlap)');
            $this->table(['Flag tambahan', 'Kandidat'], collect($data['coflags'])->map(fn ($v, $k) => [$k, $v])->values()->all());

            if ($this->option('details')) {
                $this->line('DETAIL KANDIDAT (top ' . $limit . ' dari ' . count($data['rows']) . ')');
                $this->table(['Item', 'PKM', 'Obat', 'Codes', 'Raw', 'Obs', 'Class', 'Reasons'],
                    array_map(fn ($r) => [
                        $r['item_id'], $r['nama_pkm'], $r['nama_obat'], implode(' | ', $r['codes']),
                        $r['raw_count'], $r['occurrences'], $r['classification'],
                        implode(', ', array_merge($r['integrity_errors'], $r['review_reasons'])) ?: '-',
                    ], array_slice($data['rows'], 0, $limit)));
            }
            $this->warn('READ_ONLY - ALIAS_DUPLICATE sudah dikelompokkan pada effective layer. Tidak menghapus raw, tidak menutup issue, tidak mengesahkan stok.');
            return $data['summary']['verification'] === 'PASSED' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            if ($this->output->isVeryVerbose()) {
                $this->line($e->getTraceAsString());
            }
            return self::FAILURE;
        }
    }
}
