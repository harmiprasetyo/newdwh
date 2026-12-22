<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiAliasDuplicateService
{
    private const MAX_OCCURRENCES = 25000;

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
            'id', 'scope', 'snapshot_run_id', 'compare_run_id', 'reporting_status',
        ]);
    }

    /**
     * Read from one frozen effective run. Distinguish the effective candidate,
     * its source identities, distinct raw payloads, and snapshot occurrences.
     */
    public function scan(int $runId, ?int $detailItem = null): array
    {
        return DB::transaction(function () use ($runId, $detailItem) {
            $run = $this->table('effective_runs')->where('id', $runId)->first();
            abort_unless($run, 404, 'Effective run tidak ditemukan.');
            if ($run->rule_version !== BekasiEffectiveRules::VERSION
                || (int) $run->occurrences > self::MAX_OCCURRENCES
                || (int) $run->candidate_count > self::MAX_OCCURRENCES) {
                throw new RuntimeException('Versi effective run tidak cocok atau melampaui batas 25.000.');
            }
            $check = $this->audit->verify($runId);
            if ($check['verification'] !== 'PASSED') {
                throw new RuntimeException('Struktur effective run gagal diverifikasi. Jalankan effective audit.');
            }

            $issues = $this->table('quality_issues')->where('effective_run_id', $runId)
                ->where('issue_code', 'ALIAS_DUPLICATE')->orderBy('id')
                ->get(['id', 'effective_item_id', 'canonical_item_hash', 'transaction_hash', 'status'])
                ->groupBy('effective_item_id');
            $allItems = $this->table('effective_items')->where('effective_run_id', $runId)
                ->orderBy('id')->get();
            $aliasItems = $allItems->filter(function ($item) {
                return in_array('ALIAS_DUPLICATE', $this->flags($item), true);
            })->values();
            $runSummary = json_decode($run->summary, true, 512, JSON_THROW_ON_ERROR);
            // Do not silently omit an issue, flag, or unexpected source-count mismatch.
            if (count($aliasItems) !== (int) ($runSummary['flag_alias_duplicate'] ?? 0)
                || $issues->count() !== $aliasItems->count()
                || $issues->flatten(1)->count() !== $aliasItems->count()) {
                throw new RuntimeException('Jumlah flag ALIAS_DUPLICATE, issue dan summary tidak konsisten.');
            }
            $aliasIdSet = array_map('intval', $aliasItems->pluck('id')->all());
            $issueIdSet = array_map('intval', $issues->keys()->all());
            sort($aliasIdSet, SORT_NUMERIC);
            sort($issueIdSet, SORT_NUMERIC);
            if ($aliasIdSet !== $issueIdSet) {
                throw new RuntimeException('Relasi issue alias tidak sesuai dengan kandidat berflag alias.');
            }
            foreach ($allItems as $item) {
                $expectedAlias = $item->kodeMasterFaskes !== null && (int) $item->source_identity_count > 1;
                if ($expectedAlias !== in_array('ALIAS_DUPLICATE', $this->flags($item), true)) {
                    throw new RuntimeException('Flag alias tidak konsisten dengan jumlah source identity: item ' . $item->id);
                }
            }

            // Group by code without joining to members; duplicate master rows must not multiply lineage.
            $masters = DB::table('master_faskes')->where('kodeKabupaten', '3275')
                ->where('typeFaskes', 1)->select('kodeFaskes')->get()->groupBy('kodeFaskes');
            $rows = [];
            $detail = null;
            $selectedItems = $detailItem === null ? $aliasItems : $aliasItems->filter(fn ($i) => (int) $i->id === $detailItem);
            abort_if($detailItem !== null && $selectedItems->isEmpty(), 404, 'Kandidat alias tidak ditemukan pada run ini.');

            foreach ($selectedItems->chunk(200) as $batch) {
                $members = $this->table('effective_item_members as m')
                    ->leftJoin('bekasi_lplpo_raw as raw', 'raw.id', '=', 'm.raw_id')
                    ->leftJoin('bekasi_lplpo_faskes as f', 'f.id', '=', 'm.faskes_id')
                    ->leftJoin('bekasi_lplpo_sync_observations as so', 'so.id', '=', 'm.observation_id')
                    ->leftJoin('bekasi_lplpo_sync_run_pages as p', 'p.id', '=', 'so.run_page_id')
                    ->where('m.effective_run_id', $runId)
                    ->whereIn('m.effective_item_id', $batch->pluck('id')->all())
                    ->orderBy('m.id')
                    ->get([
                        'm.id', 'm.effective_item_id', 'm.observation_id', 'm.raw_id', 'm.faskes_id',
                        'm.kode_sarana', 'm.nama_pkm', 'm.kodeMasterFaskes', 'm.mapping_status',
                        'raw.payload', 'raw.payload_hash', 'f.identity_hash as current_identity_hash',
                        'f.kodeMasterFaskes as current_master', 'f.kode_sarana as current_code',
                        'p.run_id as source_run', 'p.page', 'so.row_position',
                    ])->groupBy('effective_item_id');

                foreach ($batch as $item) {
                    $issue = $issues->get($item->id, collect());
                    if ($issue->count() !== 1) {
                        throw new RuntimeException('Issue alias tidak unik untuk item ' . $item->id);
                    }
                    $issue = $issue->first();
                    if ($issue->canonical_item_hash !== $item->canonical_item_hash
                        || $issue->transaction_hash !== $item->transaction_hash) {
                        throw new RuntimeException('Hash issue dan kandidat berbeda: ' . $item->id);
                    }
                    $master = $item->kodeMasterFaskes;
                    $masterValid = $master !== null && $masters->get($master, collect())->count() === 1;
                    $row = $this->inspectItem(
                        $run, $item, $issue, $members->get($item->id, collect())->all(),
                        $masterValid, ($runSummary['canonical_membership'] ?? null) === 'YES',
                        $detailItem !== null
                    );
                    if ($detailItem === null) {
                        $rows[] = $row;
                    } else {
                        $detail = $row;
                    }
                }
            }

            if ($detailItem !== null) {
                return ['run' => $run, 'detail' => $detail];
            }

            return ['run' => $run, 'rows' => $rows] + $this->summarize($run, $rows, $runSummary);
        });
    }

    private function flags(object $item): array
    {
        $flags = json_decode($item->flags, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($flags) || !array_is_list($flags)
            || count(array_filter($flags, 'is_string')) !== count($flags)) {
            throw new RuntimeException('Format flags tidak valid pada item ' . $item->id);
        }
        return $flags;
    }

    private function inspectItem(
        object $run, object $item, object $issue, array $members,
        bool $masterValid, bool $stable, bool $detail
    ): array {
        $flags = $this->flags($item);
        $errors = [];
        $review = array_values(array_diff($flags, ['ALIAS_DUPLICATE']));
        $master = $item->kodeMasterFaskes === null ? null : (string) $item->kodeMasterFaskes;
        $quantities = BekasiAliasDuplicateRules::quantities((array) $item);
        $keys = BekasiEffectiveRules::makeKeys(
            $item->facility_key, $item->nomor_lplpo, $item->tanggal,
            (int) $item->obat_id, $item->expired_date, $quantities
        );

        if ($keys['canonical_item_hash'] !== $item->canonical_item_hash
            || $keys['transaction_hash'] !== $item->transaction_hash
            || $master === null || $item->facility_key !== 'MASTER:' . $master) {
            $errors[] = 'CANDIDATE_HASH_OR_MASTER_KEY_MISMATCH';
        }
        if (!$masterValid) {
            $review[] = 'CURRENT_MASTER_INVALID_OR_AMBIGUOUS';
        }
        if (!$stable || (int) $item->occurrence_count !== (int) $item->compare_occurrence_count) {
            $review[] = 'CANONICAL_COUNT_NOT_STABLE';
        }
        if ($issue->status !== 'OPEN') {
            $review[] = 'ISSUE_NOT_OPEN';
        }

        $sources = $raws = $payloads = $observations = [];
        foreach ($members as $member) {
            $rawId = (int) $member->raw_id;
            $sourceId = (int) $member->faskes_id;
            $observations[(int) $member->observation_id] = true;
            if ($member->mapping_status !== 'MAPPED' || (string) $member->kodeMasterFaskes !== $master) {
                $errors[] = 'FROZEN_MAPPING_MISMATCH';
            }
            if ((string) $member->current_master !== $master
                || $member->current_identity_hash === null
                || $member->current_code !== $member->kode_sarana) {
                $review[] = 'CURRENT_MAPPING_OR_IDENTITY_CHANGED';
            }
            if ((int) $member->source_run !== (int) $run->snapshot_run_id) {
                $errors[] = 'OBSERVATION_SCOPE_MISMATCH';
            }

            if (!isset($sources[$sourceId])) {
                $sources[$sourceId] = [
                    'id' => $sourceId, 'code' => $member->kode_sarana,
                    'name' => $member->nama_pkm, 'master_at_build' => $member->kodeMasterFaskes,
                    'current_master' => $member->current_master, 'occurrences' => 0,
                    'raw_ids' => [],
                ];
            }
            if ($sources[$sourceId]['code'] !== $member->kode_sarana) {
                $errors[] = 'SOURCE_IDENTITY_CODE_MISMATCH';
            }
            $sources[$sourceId]['occurrences']++;
            $sources[$sourceId]['raw_ids'][$rawId] = true;

            if (isset($raws[$rawId])) {
                if ($raws[$rawId]['source_id'] !== $sourceId) {
                    $errors[] = 'RAW_ASSIGNED_TO_MULTIPLE_SOURCE_IDENTITIES';
                }
                $raws[$rawId]['occurrences']++;
                continue;
            }

            $raws[$rawId] = [
                'raw_id' => $rawId, 'source_id' => $sourceId, 'code' => $member->kode_sarana,
                'member_id' => (int) $member->id, 'page' => $member->page,
                'position' => $member->row_position, 'occurrences' => 1,
                'source_name' => null, 'pkm' => null, 'quantities' => [],
            ];
            try {
                if (!is_string($member->payload)) {
                    throw new RuntimeException('RAW tidak tersedia.');
                }
                $raw = json_decode($member->payload, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($raw) || array_is_list($raw)) {
                    throw new RuntimeException('Payload tidak valid.');
                }
                $sorted = $raw;
                ksort($sorted);
                if (BekasiEffectiveRules::hash($sorted) !== $member->payload_hash) {
                    $errors[] = 'RAW_HASH_MISMATCH';
                }
                foreach (['smiley_kode_sarana', 'smiley_nama_fasyankes', 'nama_pkm', 'nama_obat', 'satuan', 'nomor_lplpo', 'tanggal'] as $field) {
                    if (!isset($raw[$field]) || !is_string($raw[$field])) {
                        throw new RuntimeException('Field identitas tidak valid: ' . $field);
                    }
                }

                if (trim($raw['smiley_kode_sarana']) !== $member->kode_sarana
                    || trim($raw['nama_pkm']) !== $member->nama_pkm
                    || $raw['nomor_lplpo'] !== $item->nomor_lplpo
                    || $raw['tanggal'] !== $item->tanggal
                    || ($raw['expired_date'] ?? null) !== $item->expired_date
                    || trim($raw['satuan']) !== $item->satuan) {
                    $errors[] = 'RAW_IDENTITY_MISMATCH';
                }
                if (BekasiFaskesIdentity::hash($raw['smiley_kode_sarana'], $raw['nama_pkm']) !== $member->current_identity_hash) {
                    $review[] = 'CURRENT_SOURCE_HASH_MISMATCH';
                }

                $kfa = trim($raw['kode_obat_kfa'] ?? '') ?: null;
                if ($kfa !== $item->kode_obat_kfa
                    || ($kfa === null && mb_strtolower(trim($raw['nama_obat'])) !== mb_strtolower(trim($item->nama_obat)))) {
                    $errors[] = 'RAW_DRUG_IDENTITY_MISMATCH';
                }

                $rawQuantities = BekasiAliasDuplicateRules::quantities($raw);
                if ($rawQuantities !== $quantities) {
                    $errors[] = 'RAW_QUANTITY_MISMATCH';
                }
                $payloads[] = $raw;
                $raws[$rawId]['source_name'] = $raw['smiley_nama_fasyankes'];
                $raws[$rawId]['pkm'] = $raw['nama_pkm'];
                $raws[$rawId]['quantities'] = $rawQuantities;
            } catch (\Throwable $e) {
                $errors[] = 'RAW_EVIDENCE_UNREADABLE';
                $raws[$rawId]['error'] = $e->getMessage();
            }
        }

        $codes = array_values(array_unique(array_column($sources, 'code'), SORT_STRING));
        sort($codes, SORT_STRING);
        $sourceCount = count($sources);
        $rawCount = count($raws);
        $occurrences = count($members);
        if ($sourceCount !== (int) $item->source_identity_count || $sourceCount < 2
            || $rawCount !== (int) $item->distinct_raw_count
            || $occurrences !== (int) $item->occurrence_count
            || count($observations) !== $occurrences
            || !isset($raws[(int) $item->representative_raw_id])) {
            $errors[] = 'LINEAGE_COUNTER_OR_REPRESENTATIVE_MISMATCH';
        }
        if (count($codes) < $sourceCount) {
            $review[] = 'CODE_SHARED_BY_MULTIPLE_SOURCE_IDENTITIES';
        }
        if ($occurrences > $rawCount) {
            $review[] = 'REPEATED_OBSERVATIONS';
        }
        foreach ($sources as &$source) {
            $source['raw_ids'] = array_keys($source['raw_ids']);
            if (count($source['raw_ids']) !== 1) {
                $review[] = 'MULTIPLE_RAW_PER_SOURCE';
            }
        }
        unset($source);
        $changed = BekasiAliasDuplicateRules::changedFields($payloads);
        if ($changed !== []) {
            $review[] = 'NON_ALIAS_PAYLOAD_FIELDS_DIFFER';
        }
        if ($item->variant_count > 1) {
            $review[] = 'MULTIPLE_VARIANTS';
        }

        $errors = $this->orderedUnique($errors);
        $review = $this->orderedUnique($review);
        $classification = BekasiAliasDuplicateRules::classify(count($codes), $errors, $review);
        $row = [
            'item_id' => (int) $item->id, 'issue_id' => (int) $issue->id,
            'issue_status' => $issue->status, 'master' => $master,
            'nama_pkm' => $item->nama_pkm, 'nama_obat' => $item->nama_obat,
            'satuan' => $item->satuan, 'nomor_lplpo' => $item->nomor_lplpo,
            'tanggal' => $item->tanggal, 'expired_date' => $item->expired_date,
            'codes' => $codes, 'source_count' => $sourceCount, 'raw_count' => $rawCount,
            'occurrences' => $occurrences, 'compare_occurrences' => (int) $item->compare_occurrence_count,
            'classification' => $classification, 'flags' => $flags,
            'integrity_errors' => $errors, 'review_reasons' => $review,
            'changed_fields' => $changed,
        ];
        if ($detail) {
            $row += [
                'candidate' => $item, 'sources' => array_values($sources),
                'raws' => array_values($raws), 'quantities' => $quantities,
                // Diagnostic arithmetic disabled when evidence/counters are invalid.
                'simulation' => $errors === [] && $rawCount > 0
                    ? BekasiAliasDuplicateRules::simulation($quantities, $rawCount, $occurrences)
                    : null,
            ];
        }
        return $row;
    }

    private function orderedUnique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_STRING);
        return $values;
    }

    private function summarize(object $run, array $rows, array $runSummary): array
    {
        $classes = array_fill_keys(BekasiAliasDuplicateRules::CLASSES, 0);
        $groups = $flags = $uniqueMasters = [];
        $raw = $occurrences = 0;
        foreach ($rows as $r) {
            $classes[$r['classification']]++;
            $raw += $r['raw_count'];
            $occurrences += $r['occurrences'];
            foreach (array_diff($r['flags'], ['ALIAS_DUPLICATE']) as $flag) {
                $flags[$flag] = ($flags[$flag] ?? 0) + 1;
            }
            $uniqueMasters[$r['master'] ?? 'UNMAPPED'] = true;
            // One source-code set per candidate; grouped within a master (not global code equivalence).
            $key = BekasiEffectiveRules::hash([$r['master'], $r['codes']]);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'master' => $r['master'], 'nama_pkm' => $r['nama_pkm'],
                    'codes' => $r['codes'], 'candidates' => 0, 'raw' => 0,
                    'occurrences' => 0, 'cross_code_only' => 0, 'review' => 0,
                ];
            }
            $groups[$key]['candidates']++;
            $groups[$key]['raw'] += $r['raw_count'];
            $groups[$key]['occurrences'] += $r['occurrences'];
            $groups[$key]['cross_code_only'] += (int) ($r['classification'] === 'CROSS_CODE_ONLY');
            $groups[$key]['review'] += (int) ($r['classification'] !== 'CROSS_CODE_ONLY');
        }
        $groups = array_values($groups);
        usort($groups, fn ($a, $b) => ($b['candidates'] <=> $a['candidates'])
            ?: ($a['nama_pkm'] <=> $b['nama_pkm']) ?: ($a['codes'] <=> $b['codes']));
        arsort($flags);
        $candidateCount = count($rows);
        $summary = [
            'effective_run_id' => (int) $run->id,
            'snapshot_run_id' => (int) $run->snapshot_run_id,
            'compare_run_id' => (int) $run->compare_run_id,
            'scope' => $run->scope,
            'analysis_version' => BekasiAliasDuplicateRules::VERSION,
            'effective_candidate_count' => (int) $run->candidate_count,
            'alias_issue_count' => $candidateCount,
            'alias_candidate_count' => $candidateCount,
            'cross_code_only' => $classes['CROSS_CODE_ONLY'],
            'needs_review' => $classes['NEEDS_REVIEW'],
            'same_code_multi_identity' => $classes['SAME_CODE_MULTI_IDENTITY'],
            'evidence_mismatch' => $classes['EVIDENCE_MISMATCH'],
            'master_count' => count($uniqueMasters),
            'master_code_sets' => count($groups),
            'alias_distinct_raw_sum' => $raw,
            'alias_occurrences' => $occurrences,
            'raw_rows_above_one_per_candidate' => $raw - $candidateCount,
            'occurrences_above_distinct_raw' => $occurrences - $raw,
            'canonical_membership' => $runSummary['canonical_membership'] ?? 'UNKNOWN',
            'effective_structure' => 'PASSED',
            'verification' => $classes['EVIDENCE_MISMATCH'] === 0 ? 'PASSED' : 'NEEDS_REVIEW',
            'mode' => 'READ_ONLY',
            'reporting_status' => $run->reporting_status,
        ];
        return ['summary' => $summary, 'code_sets' => $groups, 'coflags' => $flags];
    }
}
