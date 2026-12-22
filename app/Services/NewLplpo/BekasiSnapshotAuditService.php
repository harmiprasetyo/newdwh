<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiSnapshotAuditService
{
    private function runs()
    {
        return DB::table('bekasi_lplpo_sync_runs');
    }

    private function observations(int $runId)
    {
        return DB::table('bekasi_lplpo_sync_observations as so')
            ->join('bekasi_lplpo_sync_run_pages as sp', 'sp.id', '=', 'so.run_page_id')
            ->where('sp.run_id', $runId);
    }

    public function recent(?string $scope = null, int $limit = 20): array
    {
        $query = $this->runs();
        if ($scope !== null) {
            $query->where('scope', $scope);
        }

        return $query->orderByDesc('id')->limit(max(1, min(100, $limit)))
            ->get(['id', 'scope', 'status', 'page_limit', 'next_page', 'rows_received', 'started_at', 'finished_at'])
            ->map(fn ($row) => (array) $row)->all();
    }

    private function getRun(int $runId): object
    {
        $run = $this->runs()->where('id', $runId)->first();
        if (!$run) {
            throw new RuntimeException("Snapshot run ID {$runId} tidak ditemukan.");
        }
        return $run;
    }

    /** Local structural verification only. It does not certify API snapshot isolation or business semantics. */
    public function inspect(int $runId): array
    {
        return DB::transaction(fn () => $this->inspectSnapshot($runId));
    }

    private function inspectSnapshot(int $runId): array
    {
        $run = $this->getRun($runId);

        $pages = DB::table('bekasi_lplpo_sync_run_pages as sp')
            ->leftJoin('bekasi_lplpo_sync_observations as so', 'so.run_page_id', '=', 'sp.id')
            ->where('sp.run_id', $runId)
            ->select('sp.id', 'sp.page', 'sp.rows_received', 'sp.page_hash')
            ->selectRaw('COUNT(so.id) AS observation_count, MIN(so.row_position) AS first_position, MAX(so.row_position) AS last_position')
            ->groupBy('sp.id', 'sp.page', 'sp.rows_received', 'sp.page_hash')
            ->orderBy('sp.page')->get();

        $violations = [];
        $rowCount = 0;
        $expectedPage = 1;
        $nonemptyHashes = [];
        $shortPage = null;

        foreach ($pages as $p) {
            $page = (int) $p->page;
            $size = (int) $p->rows_received;
            $rowCount += (int) $p->observation_count;

            if ($page !== $expectedPage++) {
                $violations[] = "Urutan halaman salah: {$page}";
            }
            if ($size > (int) $run->page_limit || (int) $p->observation_count !== $size
                || ($size > 0 && ((int) $p->first_position !== 1 || (int) $p->last_position !== $size))) {
                $violations[] = "Jumlah/posisi observation tidak sesuai: page {$page}";
            }
            if ($shortPage !== null) {
                $violations[] = "Ada halaman setelah halaman terminal: {$page}";
            }
            if ($size < (int) $run->page_limit) {
                $shortPage = $page;
            }
            if ($size > 0) {
                if (isset($nonemptyHashes[$p->page_hash])) {
                    $violations[] = "Hash halaman berulang: {$page}";
                }
                $nonemptyHashes[$p->page_hash] = true;
            }
        }

        if ($rowCount !== (int) $run->rows_received || $expectedPage !== (int) $run->next_page) {
            $violations[] = 'Counter snapshot tidak cocok dengan riwayat halaman.';
        }
        if ($run->status === 'CAPTURED' && ($shortPage === null || !$run->finished_at)) {
            $violations[] = 'CAPTURED tanpa halaman terminal atau waktu selesai.';
        }
        if ($run->status === 'CAPTURING' && $shortPage !== null) {
            $violations[] = 'CAPTURING tetapi halaman terminal tersedia.';
        }

        $distinctRaw = (int) $this->observations($runId)->distinct()->count('so.raw_id');
        $multiPage = $this->observations($runId)->select('so.raw_id')
            ->groupBy('so.raw_id')->havingRaw('COUNT(DISTINCT sp.id) > 1');
        $crossPageRaw = DB::query()->fromSub($multiPage, 'multi_page')->count();
        $joined = $this->observations($runId)
            ->leftJoin('bekasi_lplpo_items as i', 'i.raw_id', '=', 'so.raw_id')
            ->leftJoin('bekasi_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->leftJoin('bekasi_lplpo_faskes as f', 'f.id', '=', 'r.faskes_id')
            ->leftJoin('master_faskes as m', function ($join) {
                $join->on('m.kodeFaskes', '=', 'f.kodeMasterFaskes')
                    ->where('m.kodeKabupaten', '3275')->where('m.typeFaskes', 1);
            });

        $orphan = (clone $joined)->where(function ($q) {
            $q->whereNull('i.id')->orWhereNull('r.id')->orWhereNull('f.id');
        })->count();
        if ($orphan > 0) {
            $violations[] = 'Observation tanpa relasi normalisasi yang utuh.';
        }

        $sameKey = (clone $joined)->whereNotNull('i.id')->select('i.identity_hash')
            ->groupBy('i.identity_hash')->havingRaw('COUNT(DISTINCT so.raw_id) > 1');
        $alias = (clone $joined)->whereNotNull('m.kodeFaskes')
            ->select('m.kodeFaskes', 'r.nomor_lplpo', 'r.tanggal', 'i.obat_id', 'i.expired_date')
            ->groupBy('m.kodeFaskes', 'r.nomor_lplpo', 'r.tanggal', 'i.obat_id', 'i.expired_date')
            ->havingRaw('COUNT(DISTINCT f.id) > 1');

        $complete = $run->status === 'CAPTURED' && $violations === [];
        return [
            'run_id' => $runId,
            'scope' => $run->scope,
            'status' => $run->status,
            'page_limit' => (int) $run->page_limit,
            'pages' => $pages->count(),
            'next_page' => (int) $run->next_page,
            'occurrences' => $rowCount,
            'distinct_raw' => $distinctRaw,
            'repeated_raw_occurrences' => $rowCount - $distinctRaw,
            'raw_on_multiple_pages' => $crossPageRaw,
            'same_source_item_multivariant_groups' => DB::query()->fromSub($sameKey, 'same_key')->count(),
            'cross_sarana_item_key_groups' => DB::query()->fromSub($alias, 'alias_key')->count(),
            'unmapped_occurrences' => (clone $joined)->whereNull('m.kodeFaskes')->count(),
            'started_at' => $run->started_at,
            'finished_at' => $run->finished_at ?? '-',
            'capture_structure' => $violations !== [] ? 'INVALID' : ($complete ? 'COMPLETE' : 'PARTIAL'),
            'reporting_status' => 'NOT_APPROVED',
            'violations' => $violations,
        ];
    }

    private function multiplicity(int $runId): array
    {
        return $this->observations($runId)->select('so.raw_id')
            ->selectRaw('COUNT(*) AS n')->groupBy('so.raw_id')
            ->pluck('n', 'raw_id')->all();
    }

    public function compare(int $beforeId, int $afterId): array
    {
        if ($beforeId === $afterId) {
            throw new RuntimeException('Pilih dua run berbeda.');
        }
        $before = $this->inspect($beforeId);
        $after = $this->inspect($afterId);
        if ($before['capture_structure'] !== 'COMPLETE' || $after['capture_structure'] !== 'COMPLETE') {
            throw new RuntimeException('Perbandingan memerlukan dua snapshot CAPTURED dengan struktur lengkap.');
        }
        if ($before['scope'] !== $after['scope'] || $before['page_limit'] !== $after['page_limit']) {
            throw new RuntimeException('Gunakan scope dan limit yang sama untuk perbandingan.');
        }

        return [
            'before_run' => $beforeId, 'after_run' => $afterId, 'scope' => $after['scope'],
        ] + BekasiSnapshotComparison::membership($this->multiplicity($beforeId), $this->multiplicity($afterId)) + [
            'reporting_status' => 'NOT_APPROVED',
        ];
    }
}
