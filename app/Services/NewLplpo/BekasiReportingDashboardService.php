<?php

namespace App\Services\NewLplpo;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class BekasiReportingDashboardService
{
    private const MAX_ROWS = 25000;

    public function __construct(private BekasiEffectiveAuditService $audit)
    {
    }

    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    public function runs()
    {
        return $this->table('effective_runs')->orderByDesc('id')->get([
            'id', 'scope', 'snapshot_run_id', 'compare_run_id', 'reporting_status', 'built_at',
        ]);
    }

    public function masters()
    {
        $masters = DB::table('master_faskes')
            ->where('kodePropinsi', BekasiReportingPreviewRules::PROVINCE)
            ->where('kodeKabupaten', BekasiReportingPreviewRules::CITY)
            ->where('typeFaskes', 1)
            ->orderBy('namaFaskes')->orderBy('kodeFaskes')
            ->get(['kodeFaskes', 'namaFaskes']);

        if ($masters->count() !== $masters->unique('kodeFaskes')->count()) {
            throw new RuntimeException('Master faskes duplikat pada wilayah Kota Bekasi.');
        }
        return $masters;
    }

    /**
     * All reporting coverage is scoped to ONE verified immutable effective run.
     * No queries against accumulated raw history and no cross-run quantity sums.
     */
    public function scan(int $runId, array $filters): array
    {
        return DB::transaction(function () use ($runId, $filters) {
            $run = $this->table('effective_runs')->where('id', $runId)->first();
            abort_unless($run, 404, 'Effective run tidak ditemukan.');
            abort_unless($run->rule_version === BekasiEffectiveRules::VERSION
                && (int) $run->candidate_count <= self::MAX_ROWS
                && (int) $run->occurrences <= self::MAX_ROWS, 409,
                'Versi effective run belum didukung atau melampaui batas 25.000.');
            $check = $this->audit->verify($runId);
            abort_unless($check['verification'] === 'PASSED', 409,
                'Effective run belum lulus verifikasi struktur. Jalankan effective audit.');

            $snapshot = $this->table('sync_runs')->where('id', $run->snapshot_run_id)->first();
            abort_unless($snapshot && $snapshot->status === 'CAPTURED'
                && $snapshot->scope === $run->scope, 409, 'Snapshot target tidak valid.');
            $start = $filters['from'] ?? $snapshot->start_date;
            $end = $filters['to'] ?? $snapshot->end_date;
            if ($start > $end || $start < $snapshot->start_date || $end > $snapshot->end_date) {
                throw ValidationException::withMessages([
                    'from' => 'Periode harus berada dalam scope snapshot: '
                        . $snapshot->start_date . ' s/d ' . $snapshot->end_date . '.',
                ]);
            }
            if ((new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > 731) {
                throw ValidationException::withMessages(['to' => 'Pilih periode maksimal 24 bulan (731 hari).']);
            }
            $filters['from'] = $start;
            $filters['to'] = $end;
            $faskes = $filters['faskes'] ?? '';
            $masters = $this->masters()->keyBy('kodeFaskes');
            if ($faskes !== '' && $faskes !== BekasiReportingPreviewRules::MAPPING_REVIEW && !$masters->has($faskes)) {
                throw ValidationException::withMessages(['faskes' => 'Faskes bukan master Puskesmas Kota Bekasi.']);
            }

            $items = $this->table('effective_items')->where('effective_run_id', $runId)
                ->whereBetween('tanggal', [$start, $end])
                ->select([
                    'id', 'facility_key', 'kodeMasterFaskes', 'nama_pkm', 'nomor_lplpo', 'tanggal',
                    'obat_id', 'kode_obat_kfa', 'nama_obat', 'satuan', 'expired_date',
                    'canonical_item_hash', 'transaction_hash', 'representative_raw_id',
                    'occurrence_count', 'compare_occurrence_count', 'distinct_raw_count',
                    'source_identity_count', 'flags', 'review_required',
                    'stok_optimum', 'permintaan',
                    'stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin',
                    'stok_awal_program', 'penerimaan_program', 'penggunaan_program',
                    'stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn',
                ])
                // Exact SQL decimal arithmetic; NULL propagates. Sisa is a preview
                // arithmetic result, not the actual source balance (no adjustment fields).
                ->selectRaw('(stok_awal_rutin + penerimaan_rutin_pkd - penggunaan_rutin) AS sisa_rutin')
                ->selectRaw('(stok_awal_program + penerimaan_program - penggunaan_program) AS sisa_program')
                ->selectRaw('(stok_awal_jkn + penerimaan_jkn - penggunaan_jkn) AS sisa_jkn')
                ->orderBy('id')->get();

            // Load every member of the run once, no master join that can multiply rows.
            $lineage = $this->table('effective_item_members as em')
                ->leftJoin('bekasi_lplpo_faskes as f', 'f.id', '=', 'em.faskes_id')
                ->where('em.effective_run_id', $runId)
                ->get([
                    'em.effective_item_id', 'em.faskes_id', 'em.kode_sarana', 'em.kodeMasterFaskes',
                    'em.mapping_status', 'f.kodeMasterFaskes as current_master', 'f.kode_sarana as current_code',
                ])->groupBy('effective_item_id');
            $issues = $this->table('quality_issues')->where('effective_run_id', $runId)
                ->whereNotNull('effective_item_id')->orderBy('id')
                ->get(['id', 'effective_item_id', 'issue_code', 'status'])->groupBy('effective_item_id');
            // A run-level issue has no candidate to attach to. Fail closed for
            // quantities until resolved; do not silently skip those issues.
            $runIssueCount = $this->table('quality_issues')->where('effective_run_id', $runId)
                ->whereNull('effective_item_id')->count();
            $runSummary = json_decode($run->summary, true, 512, JSON_THROW_ON_ERROR);
            $stable = ($runSummary['canonical_membership'] ?? null) === 'YES';

            $pre = $bases = [];
            // Determine whole report/drug groups BEFORE filtering by faskes/quality/search.
            foreach ($items as $item) {
                $record = $this->inspectItem($item, $masters, $lineage->get($item->id, collect()),
                    $issues->get($item->id, collect()));
                if ($runIssueCount > 0) {
                    $record['own_blockers'][] = 'RUN_LEVEL_QUALITY_ISSUE';
                }
                $base = BekasiReportingPreviewRules::baseKey($item);
                $bases[$base] ??= ['count' => 0, 'blocked' => false];
                $bases[$base]['count']++;
                $bases[$base]['blocked'] = $bases[$base]['blocked'] || $record['own_blockers'] !== [];
                $record['base'] = $base;
                $pre[] = $record;
            }

            $rows = [];
            foreach ($pre as $r) {
                if ($faskes === BekasiReportingPreviewRules::MAPPING_REVIEW) {
                    if ($r['mapping_ok']) {
                        continue;
                    }
                } elseif ($faskes !== '' && $r['master'] !== $faskes) {
                    continue;
                }

                $item = $r['item'];
                $base = $bases[$r['base']];
                $r['blockers'] = BekasiReportingPreviewRules::blockers(
                    $r['own_blockers'], $base['count'], $stable,
                    $base['count'] > 1 && $base['blocked']
                );
                $r['preview'] = $r['blockers'] === [];
                $r['quantities'] = BekasiReportingPreviewRules::quantities($item, $r['preview']);
                // Only masked quantity fields leave this service. No unmasked candidate object in views/CSV.
                unset($r['item'], $r['own_blockers'], $r['base']);
                $rows[] = $r;
            }

            $overview = $this->summarize($rows, $masters, $faskes, $start, $end);
            return [
                'run' => $run, 'snapshot' => $snapshot, 'filters' => $filters,
                'masters' => $masters->values(), 'rows' => $rows, 'stable' => $stable,
                'run_quality_issues' => (int) ($runSummary['quality_issue_count'] ?? 0),
            ] + $overview;
        });
    }

    private function inspectItem(object $item, $masters, $members, $issues): array
    {
        $masterCode = $item->kodeMasterFaskes === null ? null : (string) $item->kodeMasterFaskes;
        $master = $masterCode === null ? null : $masters->get($masterCode);
        // Master options are from the CURRENT city catalog; identities are frozen at build.
        $regionMaster = $master && $item->facility_key === 'MASTER:' . $masterCode ? $masterCode : null;
        $mappingOk = $regionMaster !== null && $members->count() > 0;
        foreach ($members as $member) {
            if ($member->mapping_status !== 'MAPPED'
                || (string) $member->kodeMasterFaskes !== $regionMaster
                || (string) $member->current_master !== $regionMaster
                || $member->current_code !== $member->kode_sarana) {
                $mappingOk = false;
            }
        }
        $flags = json_decode($item->flags, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($flags) || !array_is_list($flags)
            || count(array_filter($flags, 'is_string')) !== count($flags)) {
            throw new RuntimeException('Flags invalid pada effective item ' . $item->id);
        }
        $blockers = array_merge($flags, $issues->pluck('issue_code')->all());
        if ((bool) $item->review_required) {
            $blockers[] = 'REVIEW_REQUIRED';
        }
        if (!$mappingOk) {
            $blockers[] = 'CURRENT_MAPPING_NOT_VALID';
        }
        if ((int) $item->occurrence_count !== 1 || (int) $item->distinct_raw_count !== 1
            || (int) $item->source_identity_count !== 1 || $members->count() !== 1
            || (int) $item->compare_occurrence_count !== 1) {
            $blockers[] = 'CANDIDATE_MULTIPLICITY_NOT_ONE';
        }
        try {
            $keys = BekasiEffectiveRules::makeKeys(
                $item->facility_key, $item->nomor_lplpo, $item->tanggal,
                (int) $item->obat_id, $item->expired_date, (array) $item
            );
            if ($keys['canonical_item_hash'] !== $item->canonical_item_hash
                || $keys['transaction_hash'] !== $item->transaction_hash) {
                $blockers[] = 'CANDIDATE_HASH_MISMATCH';
            }
        } catch (RuntimeException $e) {
            $blockers[] = 'INVALID_QUANTITY';
        }

        $name = $master && $regionMaster !== null ? $master->namaFaskes : $item->nama_pkm;
        $codes = $members->pluck('kode_sarana')->unique()->sort()->values()->all();
        return [
            'item' => $item, 'item_id' => (int) $item->id,
            'report_key' => BekasiReportingPreviewRules::reportKey($item),
            'facility_key' => $item->facility_key, 'master' => $regionMaster,
            'master_at_build' => $masterCode, 'mapping_ok' => $mappingOk,
            'nama_pkm' => $name, 'nomor_lplpo' => $item->nomor_lplpo, 'tanggal' => $item->tanggal,
            'obat_id' => (int) $item->obat_id, 'kode_kfa' => $item->kode_obat_kfa,
            'nama_obat' => $item->nama_obat, 'satuan' => $item->satuan,
            'expired_date' => $item->expired_date, 'codes' => $codes,
            'own_blockers' => $blockers, 'flags' => $flags,
            'issue_id' => $issues->first()?->id, 'occurrences' => (int) $item->occurrence_count,
        ];
    }

    private function summarize(array $rows, $masters, string $faskes, string $start, string $end): array
    {
        $months = BekasiReportingPreviewRules::monthRanges($start, $end);
        $reports = $coverage = $reported = $drugs = $flagCounts = [];
        $preview = $mappedCount = 0;
        // Include current master rows with no captured data; do not call them "not reporting".
        if ($faskes !== BekasiReportingPreviewRules::MAPPING_REVIEW) {
            foreach ($masters as $code => $master) {
                $code = (string) $code;
                if ($faskes !== '' && $faskes !== $code) {
                    continue;
                }
                $coverage['MASTER:' . $code] = $this->coverageRow($code, $master->namaFaskes, true);
            }
        }
        $denominator = count($coverage);

        foreach ($rows as $r) {
            $key = $r['report_key'];
            $facilityKey = $r['master'] !== null ? 'MASTER:' . $r['master'] : 'SOURCE_GROUP:' . $r['facility_key'];
            $month = substr($r['tanggal'], 0, 7);
            $coverage[$facilityKey] ??= $this->coverageRow($r['master'], $r['nama_pkm'], $r['master'] !== null);
            if (!isset($reports[$key])) {
                $reports[$key] = [
                    'key' => $key, 'master' => $r['master'], 'nama_pkm' => $r['nama_pkm'],
                    'nomor_lplpo' => $r['nomor_lplpo'], 'tanggal' => $r['tanggal'],
                    'candidates' => 0, 'preview_items' => 0, 'withheld_items' => 0,
                    'mapping_review' => 0, 'mapped_items' => 0, 'drug_ids' => [], 'codes' => [],
                ];
                $months[$month]['reports']++;
                $coverage[$facilityKey]['reports']++;
            }

            // Contradictory master assignments under one frozen report identity
            // would make coverage counters ambiguous. Fail closed rather than split.
            if ($reports[$key]['master'] !== $r['master']) {
                throw new RuntimeException('Master pada identitas laporan effective tidak konsisten.');
            }
            $reports[$key]['candidates']++;
            $reports[$key]['preview_items'] += (int) $r['preview'];
            $reports[$key]['withheld_items'] += (int) !$r['preview'];
            $reports[$key]['mapping_review'] += (int) !$r['mapping_ok'];
            $reports[$key]['mapped_items'] += (int) $r['mapping_ok'];
            $reports[$key]['drug_ids'][$r['obat_id']] = true;
            foreach ($r['codes'] as $code) {
                $reports[$key]['codes'][(string) $code] = true;
            }
            $coverage[$facilityKey]['candidates']++;
            $coverage[$facilityKey]['preview_items'] += (int) $r['preview'];
            $coverage[$facilityKey]['withheld_items'] += (int) !$r['preview'];
            $coverage[$facilityKey]['mapping_review'] += (int) !$r['mapping_ok'];
            $coverage[$facilityKey]['mapped_items'] += (int) $r['mapping_ok'];
            $months[$month]['candidates']++;
            $months[$month]['preview_items'] += (int) $r['preview'];
            $months[$month]['withheld_items'] += (int) !$r['preview'];
            if ($r['mapping_ok'] && $r['master'] !== null) {
                $months[$month]['master_keys'][$r['master']] = true;
                $reported[$r['master']] = true;
            }

            foreach ($r['flags'] as $flag) {
                $flagCounts[$flag] = ($flagCounts[$flag] ?? 0) + 1;
            }
            $drugs[$r['obat_id']] = true;
            $preview += (int) $r['preview'];
            $mappedCount += (int) $r['mapping_ok'];
        }

        foreach ($reports as &$report) {
            $report['drug_count'] = count($report['drug_ids']);
            unset($report['drug_ids']);
            $report['codes'] = array_keys($report['codes']);
            $report['status'] = $report['withheld_items'] === 0 ? 'PREVIEW_ONLY'
                : ($report['preview_items'] > 0 ? 'PARTIAL_PREVIEW' : 'WITHHELD');
        }
        unset($report);
        foreach ($months as &$month) {
            $month['mapped_faskes'] = count($month['master_keys']);
            unset($month['master_keys']);
        }
        unset($month);
        foreach ($coverage as &$c) {
            $c['status'] = $c['reports'] === 0 ? 'NO_CAPTURED_REPORT'
                : ($c['mapping_review'] > 0 ? 'MAPPING_REVIEW' : 'CAPTURED');
        }
        unset($c);
        $reports = array_values($reports);
        usort($reports, fn ($a, $b) => ($b['tanggal'] <=> $a['tanggal']) ?: ($a['nama_pkm'] <=> $b['nama_pkm'])
            ?: ($a['nomor_lplpo'] <=> $b['nomor_lplpo']));
        $coverage = array_values($coverage);
        usort($coverage, fn ($a, $b) => ($b['reports'] <=> $a['reports']) ?: ($a['nama_pkm'] <=> $b['nama_pkm']));
        arsort($flagCounts);

        return [
            'summary' => [
                'reports' => count($reports),
                'mapped_faskes' => count($reported),
                'master_total' => $faskes === BekasiReportingPreviewRules::MAPPING_REVIEW ? null : $denominator,
                'candidates' => count($rows), 'preview_items' => $preview,
                'withheld_items' => count($rows) - $preview, 'mapping_review_items' => count($rows) - $mappedCount,
                'drug_count' => count($drugs), 'scope_mode' => 'PREVIEW_ONLY',
            ],
            'months' => array_values($months), 'coverage' => $coverage,
            'reports' => $reports, 'flag_counts' => $flagCounts,
        ];
    }

    private function coverageRow(?string $master, string $name, bool $catalog): array
    {
        return [
            'master' => $master, 'nama_pkm' => $name, 'catalog' => $catalog,
            'reports' => 0, 'candidates' => 0, 'preview_items' => 0, 'withheld_items' => 0,
            'mapping_review' => 0, 'mapped_items' => 0,
        ];
    }
}
