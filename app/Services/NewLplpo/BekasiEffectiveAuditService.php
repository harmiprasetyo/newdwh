<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiEffectiveAuditService
{
    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    public function recent(int $limit): array
    {
        return $this->table('effective_runs')->orderByDesc('id')->limit($limit)
            ->get(['id', 'snapshot_run_id', 'compare_run_id', 'scope', 'status', 'occurrences',
                'candidate_count', 'review_count', 'reporting_status', 'built_at'])
            ->map(fn ($row) => (array) $row)->all();
    }

    private function getRun(int $id): object
    {
        $run = $this->table('effective_runs')->where('id', $id)->first();
        if (!$run) {
            throw new RuntimeException('Effective run tidak ditemukan: ' . $id);
        }
        return $run;
    }

    /**
     * Verify immutable build membership and counters, not business correctness.
     * A passing check is NOT permission to use candidates in final reporting.
     */
    public function verify(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $run = $this->getRun($id);
            $summary = json_decode($run->summary, true, 512, JSON_THROW_ON_ERROR);
            $items = $this->table('effective_items')->where('effective_run_id', $id);
            $members = $this->table('effective_item_members')->where('effective_run_id', $id);
            $sourceCount = $this->table('sync_observations as so')
                ->join('bekasi_lplpo_sync_run_pages as sp', 'sp.id', '=', 'so.run_page_id')
                ->where('sp.run_id', $run->snapshot_run_id)->count();

            $badLinks = $this->table('effective_item_members as em')
                ->join('bekasi_lplpo_effective_items as ei', 'ei.id', '=', 'em.effective_item_id')
                ->join('bekasi_lplpo_sync_observations as so', 'so.id', '=', 'em.observation_id')
                ->join('bekasi_lplpo_sync_run_pages as sp', 'sp.id', '=', 'so.run_page_id')
                ->join('bekasi_lplpo_items as i', 'i.id', '=', 'em.item_id')
                ->where('em.effective_run_id', $id)
                ->where(function ($q) use ($run) {
                    $q->whereColumn('ei.effective_run_id', '!=', 'em.effective_run_id')
                        ->orWhereColumn('so.raw_id', '!=', 'em.raw_id')
                        ->orWhereColumn('i.raw_id', '!=', 'em.raw_id')
                        ->orWhere('sp.run_id', '!=', $run->snapshot_run_id);
                })->count();

            $counts = $this->table('effective_item_members as em')
                ->where('em.effective_run_id', $id)->groupBy('em.effective_item_id')
                ->select('em.effective_item_id')
                ->selectRaw('COUNT(*) AS n, COUNT(DISTINCT em.raw_id) AS raw_n, COUNT(DISTINCT em.faskes_id) AS source_n');

            $wrongCounts = $this->table('effective_items as ei')
                ->leftJoinSub($counts, 'mc', 'mc.effective_item_id', '=', 'ei.id')
                ->where('ei.effective_run_id', $id)
                ->where(function ($q) {
                    $q->whereNull('mc.n')->orWhereColumn('ei.occurrence_count', '!=', 'mc.n')
                        ->orWhereColumn('ei.distinct_raw_count', '!=', 'mc.raw_n')
                        ->orWhereColumn('ei.source_identity_count', '!=', 'mc.source_n');
                })->count();

            $wrongRepresentatives = $this->table('effective_items as ei')
                ->where('ei.effective_run_id', $id)
                ->whereNotExists(function ($q) {
                    $q->selectRaw('1')->from('bekasi_lplpo_effective_item_members as em')
                        ->whereColumn('em.effective_item_id', 'ei.id')
                        ->whereColumn('em.effective_run_id', 'ei.effective_run_id')
                        ->whereColumn('em.raw_id', 'ei.representative_raw_id');
                })->count();

            $badIssueLinks = $this->table('quality_issues as qi')
                ->join('bekasi_lplpo_effective_items as ei', 'ei.id', '=', 'qi.effective_item_id')
                ->where('qi.effective_run_id', $id)
                ->whereColumn('ei.effective_run_id', '!=', 'qi.effective_run_id')->count();

            $n = (int) (clone $items)->count();
            $review = (int) (clone $items)->where('review_required', true)->count();
            $memberCount = (int) (clone $members)->count();
            $distinct = (int) (clone $members)->distinct()->count('observation_id');
            $rawCount = (int) (clone $members)->distinct()->count('raw_id');
            $issues = (int) $this->table('quality_issues')->where('effective_run_id', $id)->count();
            $passed = $n === (int) $run->candidate_count
                && $review === (int) $run->review_count
                && $memberCount === (int) $run->occurrences
                && $memberCount === (int) $sourceCount && $memberCount === $distinct
                && $rawCount === (int) $summary['distinct_raw']
                && $issues === (int) $summary['quality_issue_count']
                && $badLinks === 0 && $wrongCounts === 0 && $wrongRepresentatives === 0 && $badIssueLinks === 0
                && $run->status === 'CANDIDATE' && $run->reporting_status === 'NOT_APPROVED';

            return [
                'effective_run_id' => $id, 'snapshot_run_id' => $run->snapshot_run_id,
                'compare_run_id' => $run->compare_run_id, 'scope' => $run->scope,
                'source_occurrences' => $sourceCount, 'member_count' => $memberCount,
                'distinct_observations' => $distinct, 'distinct_raw' => $rawCount,
                'candidate_count' => $n, 'review_count' => $review, 'quality_issue_count' => $issues,
                'invalid_member_links' => $badLinks, 'incorrect_candidate_counts' => $wrongCounts,
                'invalid_representatives' => $wrongRepresentatives, 'invalid_issue_links' => $badIssueLinks,
                'canonical_membership' => $summary['canonical_membership'],
                'verification' => $passed ? 'PASSED' : 'FAILED',
                'reporting_status' => $run->reporting_status,
            ];
        });
    }

    public function issues(int $id, int $limit, ?string $type = null): array
    {
        $this->getRun($id);
        $query = $this->table('quality_issues as qi')
            ->leftJoin('bekasi_lplpo_effective_items as ei', 'ei.id', '=', 'qi.effective_item_id')
            ->where('qi.effective_run_id', $id);
        if ($type !== null) {
            $query->where('qi.issue_code', strtoupper(trim($type)));
        }
        return $query->orderBy('qi.id')->limit($limit)
            ->get(['qi.id', 'qi.effective_item_id', 'qi.issue_code', 'qi.severity',
                'qi.status', 'qi.details', 'ei.nama_pkm', 'ei.nama_obat'])
            ->map(function ($row) {
                $c = json_decode($row->details, true, 512, JSON_THROW_ON_ERROR)['candidate'];
                return [$row->id, $row->effective_item_id ?? '-', $row->issue_code, $row->severity,
                    $row->nama_pkm ?? $c['nama_pkm'], $row->nama_obat ?? $c['nama_obat'], $row->status];
            })->all();
    }

    public function item(int $runId, int $itemId, int $limit): array
    {
        $item = $this->table('effective_items')->where('effective_run_id', $runId)->where('id', $itemId)->first();
        if (!$item) {
            throw new RuntimeException('Item kandidat tidak ditemukan pada effective run tersebut.');
        }
        $members = $this->table('effective_item_members as em')
            ->join('bekasi_lplpo_sync_observations as so', 'so.id', '=', 'em.observation_id')
            ->join('bekasi_lplpo_sync_run_pages as sp', 'sp.id', '=', 'so.run_page_id')
            ->where('em.effective_run_id', $runId)->where('em.effective_item_id', $itemId)
            ->orderBy('sp.page')->orderBy('so.row_position')->limit($limit)
            ->get(['em.observation_id', 'sp.page', 'so.row_position', 'em.raw_id',
                'em.kode_sarana', 'em.nama_pkm', 'em.kodeMasterFaskes', 'em.mapping_status'])
            ->map(fn ($row) => (array) $row)->all();
        return ['item' => (array) $item, 'members' => $members];
    }
}
