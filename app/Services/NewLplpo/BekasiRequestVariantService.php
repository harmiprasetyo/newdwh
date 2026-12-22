<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiRequestVariantService
{
    private const MAX_CANDIDATES = 25000;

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
     * Classify all multi-candidate canonical groups at runtime, using an explicit run.
     * Read-only: original issue codes, effective runs and raw records are unchanged.
     */
    public function scan(int $runId): array
    {
        return DB::transaction(function () use ($runId) {
            $run = $this->table('effective_runs')->where('id', $runId)->first();
            if (!$run) {
                throw new RuntimeException('Effective run tidak ditemukan: ' . $runId);
            }
            $count = (int) $this->table('effective_items')->where('effective_run_id', $runId)->count();
            if ($count !== (int) $run->candidate_count || $count > self::MAX_CANDIDATES) {
                throw new RuntimeException('Counter kandidat tidak cocok atau melampaui batas audit 25.000.');
            }

            $multi = $this->table('effective_items')->where('effective_run_id', $runId)
                ->groupBy('canonical_item_hash')->havingRaw('COUNT(*) > 1')
                ->select('canonical_item_hash');

            $rows = $this->table('effective_items')->where('effective_run_id', $runId)
                ->whereIn('canonical_item_hash', $multi)
                ->orderBy('canonical_item_hash')->orderBy('id')
                ->get();

            // Compare current candidate groups; original issue status is never rewritten.
            $issueIds = $this->table('quality_issues')->where('effective_run_id', $runId)
                ->where('issue_code', 'MULTIVARIANT')->whereNotNull('effective_item_id')
                ->orderBy('id')->pluck('id', 'effective_item_id');

            $groups = [];
            $summary = [
                'run_id' => $runId,
                'classification_version' => BekasiRequestVariantClassifier::VERSION,
                'scope' => $run->scope,
                'total_candidates' => $count,
                'multivariant_groups' => 0,
                'multivariant_candidates' => 0,
                'request_only_groups' => 0,
                'request_only_candidates' => 0,
                'zero_positive_pair_groups' => 0,
                'other_request_pattern_groups' => 0,
                'other_multivariant_groups' => 0,
                'request_only_unmapped_groups' => 0,
                'request_only_invalid_master_groups' => 0,
                'request_only_different_batch_groups' => 0,
                'reporting_status' => $run->reporting_status,
                'action' => 'READ_ONLY',
            ];

            foreach ($rows->groupBy('canonical_item_hash') as $hash => $collection) {
                $items = $collection->values()->all();
                $classification = BekasiRequestVariantClassifier::classify($items);
                $first = $items[0];
                $flags = [];
                $issues = [];

                foreach ($items as $item) {
                    $decoded = json_decode($item->flags, true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($decoded)) {
                        throw new RuntimeException('Flag kandidat tidak valid: ' . $item->id);
                    }
                    $flags = array_merge($flags, $decoded);
                    if ($issueIds->has($item->id)) {
                        $issues[(int) $item->id] = (int) $issueIds->get($item->id);
                    }
                }
                $flags = array_values(array_unique($flags));
                sort($flags);

                $group = $classification + [
                    'canonical_item_hash' => (string) $hash,
                    'nama_pkm' => $first->nama_pkm,
                    'kode_master' => $first->kodeMasterFaskes,
                    'nama_obat' => $first->nama_obat,
                    'satuan' => $first->satuan,
                    'nomor_lplpo' => $first->nomor_lplpo,
                    'tanggal' => $first->tanggal,
                    'expired_date' => $first->expired_date,
                    'flags' => $flags,
                    'issue_ids' => $issues,
                    'mapping_status' => in_array('INVALID_MASTER', $flags, true) ? 'INVALID_MASTER'
                        : (($first->kodeMasterFaskes === null || in_array('UNMAPPED', $flags, true)) ? 'UNMAPPED' : 'MAPPED'),
                ];
                $groups[] = $group;
                $summary['multivariant_groups']++;
                $summary['multivariant_candidates'] += count($items);

                if ($group['classification'] === 'REQUEST_ONLY_VARIANT') {
                    $summary['request_only_groups']++;
                    $summary['request_only_candidates'] += count($items);
                    $summary['zero_positive_pair_groups'] += (int) ($group['pattern'] === 'ZERO_VS_POSITIVE_PAIR');
                    $summary['other_request_pattern_groups'] += (int) ($group['pattern'] === 'OTHER_REQUEST_PATTERN');
                    $summary['request_only_unmapped_groups'] += (int) ($group['mapping_status'] === 'UNMAPPED');
                    $summary['request_only_invalid_master_groups'] += (int) ($group['mapping_status'] === 'INVALID_MASTER');
                    $summary['request_only_different_batch_groups'] += (int) in_array('DIFFERENT_BATCH', $flags, true);
                } else {
                    $summary['other_multivariant_groups']++;
                }
            }

            usort($groups, fn ($a, $b) => [$a['nama_pkm'], $a['nama_obat'], $a['canonical_item_hash']]
                <=> [$b['nama_pkm'], $b['nama_obat'], $b['canonical_item_hash']]);

            return ['run' => $run, 'summary' => $summary, 'groups' => $groups];
        });
    }
}
