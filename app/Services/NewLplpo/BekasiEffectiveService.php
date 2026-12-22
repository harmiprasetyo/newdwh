<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiEffectiveService
{
    // Bound in-memory grouping; fail instead of silently truncating a snapshot.
    private const MAX_OCCURRENCES = 25000;

    public function __construct(private BekasiSnapshotAuditService $snapshotAudit)
    {
    }

    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    /**
     * Load observations, not all historical raw rows. A candidate retains
     * multiplicity and all lineage; the normalized quantities are never summed.
     */
    private function load(int $runId, int $expected, bool $keepMembers): array
    {
        $groups = [];
        $seen = 0;
        $lastObservation = 0;
        $digest = hash_init('sha256');

        $query = $this->table('sync_observations as so')
            ->join('bekasi_lplpo_sync_run_pages as sp', 'sp.id', '=', 'so.run_page_id')
            ->join('bekasi_lplpo_raw as raw', 'raw.id', '=', 'so.raw_id')
            ->join('bekasi_lplpo_items as i', 'i.raw_id', '=', 'so.raw_id')
            ->join('bekasi_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->join('bekasi_lplpo_faskes as f', 'f.id', '=', 'r.faskes_id')
            ->join('bekasi_lplpo_obat as o', 'o.id', '=', 'i.obat_id')
            ->join('bekasi_lplpo_satuan as u', 'u.id', '=', 'o.satuan_id')
            ->leftJoin('master_faskes as m', function ($join) {
                $join->on('m.kodeFaskes', '=', 'f.kodeMasterFaskes')
                    ->where('m.kodeKabupaten', '3275')->where('m.typeFaskes', 1);
            })
            ->where('sp.run_id', $runId)
            ->select([
                'so.id as observation_id', 'so.raw_id', 'raw.payload', 'raw.payload_hash',
                'i.id as item_id', 'i.obat_id', 'i.expired_date', 'i.stok_optimum', 'i.permintaan',
                'r.id as report_id', 'r.nomor_lplpo', 'r.tanggal',
                'f.id as faskes_id', 'f.identity_hash as faskes_hash', 'f.kode_sarana',
                'f.nama_pkm', 'f.kodeMasterFaskes as assigned_master',
                'm.kodeFaskes as valid_master', 'm.namaFaskes as master_name',
                'o.identity_hash as drug_hash', 'o.satuan_id', 'u.nama_satuan',
            ]);

        $query->chunkById(300, function ($rows) use (&$groups, &$seen, $digest, $keepMembers, &$lastObservation) {
            $stocks = [];
            $ids = $rows->pluck('item_id')->unique()->values()->all();

            foreach ($this->table('stocks as st')
                ->join('bekasi_lplpo_sources as src', 'src.id', '=', 'st.source_id')
                ->whereIn('st.item_id', $ids)
                ->get(['st.item_id', 'src.kode', 'st.stok_awal', 'st.penerimaan', 'st.penggunaan']) as $stock) {
                if (!isset(BekasiEffectiveRules::SOURCE_FIELDS[$stock->kode])
                    || isset($stocks[$stock->item_id][$stock->kode])) {
                    throw new RuntimeException('Sumber stok tidak valid/duplikat pada item ' . $stock->item_id);
                }
                $stocks[$stock->item_id][$stock->kode] = [
                    $stock->stok_awal, $stock->penerimaan, $stock->penggunaan,
                ];
            }

            foreach ($rows as $row) {
                if ((int) $row->observation_id <= $lastObservation) {
                    throw new RuntimeException('Join observation duplikat/tidak berurutan: ' . $row->observation_id);
                }
                $lastObservation = (int) $row->observation_id;
                $seen++;
                $raw = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($raw)
                    || BekasiFaskesIdentity::hash($raw['smiley_kode_sarana'], $raw['nama_pkm']) !== $row->faskes_hash
                    || $raw['nomor_lplpo'] !== $row->nomor_lplpo
                    || $raw['tanggal'] !== $row->tanggal
                    || ($raw['expired_date'] ?? null) !== $row->expired_date) {
                    throw new RuntimeException('Relasi identitas raw tidak konsisten: raw_id ' . $row->raw_id);
                }

                $sortedRaw = $raw;
                ksort($sortedRaw);
                if (BekasiEffectiveRules::hash($sortedRaw) !== $row->payload_hash) {
                    throw new RuntimeException('Payload hash tidak konsisten: raw_id ' . $row->raw_id);
                }
                $kfa = trim($raw['kode_obat_kfa'] ?? '') ?: null;
                $drugIdentity = [
                    'kfa' => $kfa,
                    'name' => $kfa ? null : mb_strtolower(trim($raw['nama_obat'])),
                    'unit' => (int) $row->satuan_id,
                ];
                // Same legacy hash encoding and keys as BekasiImportService.
                if (BekasiEffectiveRules::hash($drugIdentity) !== $row->drug_hash
                    || trim($raw['satuan']) !== $row->nama_satuan) {
                    throw new RuntimeException('Relasi obat/satuan tidak konsisten: raw_id ' . $row->raw_id);
                }

                $mapping = $row->valid_master !== null ? 'MAPPED'
                    : ($row->assigned_master === null ? 'UNMAPPED' : 'INVALID_MASTER');
                $masterCode = $mapping === 'MAPPED' ? (string) $row->valid_master : null;
                $facility = $masterCode !== null ? 'MASTER:' . $masterCode : 'SOURCE:' . $row->faskes_hash;
                $quantities = ['stok_optimum' => $row->stok_optimum, 'permintaan' => $row->permintaan];
                $stockRows = $stocks[$row->item_id] ?? [];
                if (count($stockRows) !== count(BekasiEffectiveRules::SOURCE_FIELDS)) {
                    throw new RuntimeException('Tiga sumber stok wajib tersedia: item_id ' . $row->item_id);
                }
                foreach (BekasiEffectiveRules::SOURCE_FIELDS as $code => $fields) {
                    $quantities += array_combine($fields, $stockRows[$code]);
                }

                foreach ($quantities as $field => $value) {
                    if (!array_key_exists($field, $raw)
                        || BekasiEffectiveRules::decimal($value) !== BekasiEffectiveRules::decimal($raw[$field])) {
                        throw new RuntimeException('Kuantitas normalisasi berbeda dari raw: ' . $row->raw_id . ' / ' . $field);
                    }
                }

                $keys = BekasiEffectiveRules::makeKeys(
                    $facility, $row->nomor_lplpo, $row->tanggal, (int) $row->obat_id,
                    $row->expired_date, $quantities
                );
                $key = $keys['canonical_item_hash'] . ':' . $keys['transaction_hash'];
                $candidate = [
                    'canonical_item_hash' => $keys['canonical_item_hash'],
                    'transaction_hash' => $keys['transaction_hash'],
                    'facility_key' => $facility,
                    'kodeMasterFaskes' => $masterCode,
                    'nama_pkm' => trim($row->master_name ?? $raw['nama_pkm']),
                    'nomor_lplpo' => $row->nomor_lplpo,
                    'tanggal' => $row->tanggal,
                    'obat_id' => (int) $row->obat_id,
                    'kode_obat_kfa' => $kfa,
                    'nama_obat' => $raw['nama_obat'],
                    'satuan' => trim($raw['satuan']),
                    'expired_date' => $row->expired_date,
                    'representative_raw_id' => (int) $row->raw_id,
                ] + $keys['quantities'];

                $member = [
                    'observation_id' => (int) $row->observation_id,
                    'raw_id' => (int) $row->raw_id,
                    'item_id' => (int) $row->item_id,
                    'faskes_id' => (int) $row->faskes_id,
                    'report_id' => (int) $row->report_id,
                    'kode_sarana' => $row->kode_sarana,
                    'nama_pkm' => trim($raw['nama_pkm']),
                    'kodeMasterFaskes' => $row->assigned_master === null ? null : (string) $row->assigned_master,
                    'mapping_status' => $mapping,
                ];
                // Includes mapping and labels so that an edit generates a new immutable build.
                hash_update($digest, BekasiEffectiveRules::json([$candidate, $member, $row->payload_hash]) . "\n");

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'candidate' => $candidate, 'base_hash' => $keys['base_hash'],
                        'stock_hash' => $keys['stock_hash'], 'mapping' => $mapping,
                        'occurrences' => 0, 'raw_ids' => [], 'source_ids' => [], 'members' => [],
                    ];
                }
                $group = &$groups[$key];
                // A deterministic display representative, not an instruction to prefer old/latest values.
                if ($candidate['representative_raw_id'] < $group['candidate']['representative_raw_id']) {
                    $group['candidate'] = $candidate;
                }
                $group['occurrences']++;
                $group['raw_ids'][$row->raw_id] = true;
                $group['source_ids'][$row->faskes_id] = true;
                if ($keepMembers) {
                    $group['members'][] = $member;
                }
                unset($group);
            }
        }, 'so.id', 'observation_id');

        if ($seen !== $expected) {
            throw new RuntimeException("Jumlah observation tidak konsisten pada run {$runId}: {$seen} / {$expected}. Periksa relasi atau master duplikat.");
        }
        ksort($groups);

        return ['groups' => $groups, 'digest' => hash_final($digest)];
    }

    private function plan(int $runId, int $compareId): array
    {
        if ($compareId >= $runId) {
            throw new RuntimeException('Run pembanding harus lebih awal dari run target.');
        }
        $before = $this->snapshotAudit->inspect($compareId);
        $after = $this->snapshotAudit->inspect($runId);
        foreach ([$before, $after] as $snapshot) {
            if ($snapshot['capture_structure'] !== 'COMPLETE' || $snapshot['status'] !== 'CAPTURED') {
                throw new RuntimeException('Kedua snapshot harus CAPTURED dan COMPLETE.');
            }
            if ($snapshot['occurrences'] < 1 || $snapshot['occurrences'] > self::MAX_OCCURRENCES) {
                throw new RuntimeException('Snapshot kosong atau melebihi batas 25000 observation.');
            }
        }
        if ($before['scope'] !== $after['scope'] || $before['page_limit'] !== $after['page_limit']) {
            throw new RuntimeException('Scope dan page limit kedua snapshot harus sama.');
        }

        $previous = $this->load($compareId, $before['occurrences'], false);
        $current = $this->load($runId, $after['occurrences'], true);
        $beforeGroups = $previous['groups'];
        $groups = $current['groups'];
        $beforeCounts = array_map(fn ($g) => $g['occurrences'], $beforeGroups);
        $afterCounts = array_map(fn ($g) => $g['occurrences'], $groups);
        $comparison = BekasiEffectiveRules::compareCounts($beforeCounts, $afterCounts);

        $variantCounts = $expirySets = $stockCounts = [];
        foreach ($groups as $g) {
            $canonical = $g['candidate']['canonical_item_hash'];
            $base = $g['base_hash'];
            $variantCounts[$canonical] = ($variantCounts[$canonical] ?? 0) + 1;
            $expirySets[$base][$canonical] = true;
            if ($g['stock_hash'] !== null) {
                $stockKey = $base . ':' . $g['stock_hash'];
                $stockCounts[$stockKey] = ($stockCounts[$stockKey] ?? 0) + 1;
            }
        }

        $review = $issues = 0;
        $flagCounts = [];
        foreach ($groups as $key => &$g) {
            $candidate = &$g['candidate'];
            $canonical = $candidate['canonical_item_hash'];
            $variants = $variantCounts[$canonical];
            $stockKey = $g['base_hash'] . ':' . $g['stock_hash'];
            $compareCount = $beforeCounts[$key] ?? 0;
            $flags = BekasiEffectiveRules::flags(
                $g['mapping'], $g['occurrences'], count($g['raw_ids']), count($g['source_ids']),
                $variants, count($expirySets[$g['base_hash']]),
                $g['stock_hash'] !== null && ($stockCounts[$stockKey] ?? 0) > 1,
                $compareCount
            );
            $candidate += [
                'occurrence_count' => $g['occurrences'],
                'compare_occurrence_count' => $compareCount,
                'distinct_raw_count' => count($g['raw_ids']),
                'source_identity_count' => count($g['source_ids']),
                'variant_count' => $variants,
                'status' => $flags[0] ?? 'UNIQUE',
                'review_required' => $flags !== [],
                'flags' => BekasiEffectiveRules::json($flags),
            ];
            $g['flags'] = $flags;
            $review += (int) ($flags !== []);
            $issues += count($flags);
            foreach ($flags as $flag) {
                $flagCounts[$flag] = ($flagCounts[$flag] ?? 0) + 1;
            }
            unset($candidate);
        }
        unset($g);

        $missing = array_diff_key($beforeGroups, $groups);
        if ($missing !== []) {
            $flagCounts['MISSING_CANDIDATE'] = count($missing);
            $issues += count($missing);
        }
        ksort($flagCounts);

        $summary = [
            'snapshot_run' => $runId, 'compare_run' => $compareId, 'scope' => $after['scope'],
            'rule_version' => BekasiEffectiveRules::VERSION,
            'before_occurrences' => $before['occurrences'], 'occurrences' => $after['occurrences'],
            'distinct_raw' => $after['distinct_raw'], 'candidate_count' => count($groups),
            'review_count' => $review, 'unique_without_flags' => count($groups) - $review,
            'quality_issue_count' => $issues,
        ] + $comparison + ['reporting_status' => 'NOT_APPROVED'];

        foreach ($flagCounts as $flag => $count) {
            $summary['flag_' . strtolower($flag)] = $count;
        }

        return [
            'summary' => $summary, 'groups' => $groups, 'missing' => $missing,
            'hash' => BekasiEffectiveRules::hash([
                BekasiEffectiveRules::VERSION, $runId, $compareId, $current['digest'], $previous['digest'],
            ]),
        ];
    }

    public function build(int $runId, int $compareId, bool $execute): array
    {
        return DB::transaction(function () use ($runId, $compareId, $execute) {
            $plan = $this->plan($runId, $compareId);
            $summary = $plan['summary'];
            if (!$execute) {
                return ['result' => 'DRY_RUN', 'effective_run_id' => null, 'summary' => $summary];
            }

            $existing = $this->table('effective_runs')->where('build_hash', $plan['hash'])->first();
            if ($existing) {
                $check = app(BekasiEffectiveAuditService::class)->verify((int) $existing->id);
                if ($check['verification'] !== 'PASSED') {
                    throw new RuntimeException('Build lama tidak lulus verifikasi; jangan dipakai ulang.');
                }
                return ['result' => 'REUSED', 'effective_run_id' => (int) $existing->id, 'summary' => $summary];
            }

            $now = now();
            $timestamps = ['created_at' => $now, 'updated_at' => $now];
            $id = $this->table('effective_runs')->insertGetId([
                'snapshot_run_id' => $runId, 'compare_run_id' => $compareId, 'scope' => $summary['scope'],
                'rule_version' => BekasiEffectiveRules::VERSION, 'build_hash' => $plan['hash'],
                'status' => 'CANDIDATE', 'reporting_status' => 'NOT_APPROVED',
                'occurrences' => $summary['occurrences'], 'candidate_count' => $summary['candidate_count'],
                'review_count' => $summary['review_count'], 'summary' => BekasiEffectiveRules::json($summary),
                'built_at' => $now,
            ] + $timestamps);

            $members = $issues = [];
            foreach ($plan['groups'] as $g) {
                $itemId = $this->table('effective_items')->insertGetId(
                    $g['candidate'] + ['effective_run_id' => $id] + $timestamps
                );
                foreach ($g['members'] as $member) {
                    $members[] = $member + ['effective_run_id' => $id, 'effective_item_id' => $itemId] + $timestamps;
                    if (count($members) >= 200) {
                        $this->table('effective_item_members')->insert($members);
                        $members = [];
                    }
                }
                foreach ($g['flags'] as $flag) {
                    $issues[] = $this->issue($id, $itemId, $flag, $g, $timestamps);
                    if (count($issues) >= 200) {
                        $this->table('quality_issues')->insert($issues);
                        $issues = [];
                    }
                }
            }
            foreach ($plan['missing'] as $g) {
                $issues[] = $this->issue($id, null, 'MISSING_CANDIDATE', $g, $timestamps);
                if (count($issues) >= 200) {
                    $this->table('quality_issues')->insert($issues);
                    $issues = [];
                }
            }
            if ($members !== []) {
                $this->table('effective_item_members')->insert($members);
            }
            if ($issues !== []) {
                $this->table('quality_issues')->insert($issues);
            }

            $check = app(BekasiEffectiveAuditService::class)->verify((int) $id);
            if ($check['verification'] !== 'PASSED') {
                throw new RuntimeException('Verifikasi gagal, transaksi build dibatalkan: ' . BekasiEffectiveRules::json($check));
            }
            return ['result' => 'CREATED', 'effective_run_id' => (int) $id, 'summary' => $summary];
        });
    }

    private function issue(int $runId, ?int $itemId, string $flag, array $g, array $timestamps): array
    {
        $candidate = $g['candidate'];
        return [
            'effective_run_id' => $runId, 'effective_item_id' => $itemId,
            'issue_code' => $flag, 'severity' => in_array($flag, [
                'UNMAPPED', 'INVALID_MASTER', 'MULTIVARIANT', 'SHARED_STOCK_VECTOR',
                'SNAPSHOT_CHANGE', 'MISSING_CANDIDATE',
            ], true) ? 'HIGH' : 'REVIEW',
            'status' => 'OPEN',
            'canonical_item_hash' => $candidate['canonical_item_hash'],
            'transaction_hash' => $candidate['transaction_hash'],
            'details' => BekasiEffectiveRules::json([
                'candidate' => $candidate, 'raw_ids' => array_keys($g['raw_ids']),
                'source_ids' => array_keys($g['source_ids']),
                'snapshot_occurrences' => $itemId === null ? 0 : $g['occurrences'],
                'compare_occurrences' => $itemId === null ? $g['occurrences'] : $candidate['compare_occurrence_count'],
            ]),
        ] + $timestamps;
    }
}
