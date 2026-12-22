<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BekasiSnapshotService
{
    private function table(string $suffix)
    {
        return DB::table('bekasi_lplpo_' . $suffix);
    }

    private function assertSchema(): void
    {
        foreach (['sync_runs', 'sync_run_pages', 'sync_observations'] as $name) {
            if (!Schema::hasTable('bekasi_lplpo_' . $name)) {
                throw new RuntimeException('Migration snapshot belum dijalankan.');
            }
        }
    }

    /**
     * Resume the current run or start one at page 1.
     * Caller holds the legacy global importer lock across the scheduled batch.
     * Old COMPLETED scopes are not fabricated as tracked snapshots.
     */
    public function open(string $start, string $end, int $limit, bool $restart): ?int
    {
        $this->assertSchema();
        $scope = $start . ':' . $end;

        return DB::transaction(function () use ($scope, $start, $end, $limit, $restart) {
            $this->table('sync_states')->insertOrIgnore([
                'scope' => $scope, 'start_date' => $start, 'end_date' => $end,
                'next_page' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $state = $this->table('sync_states')->where('scope', $scope)->lockForUpdate()->first();
            $open = $this->table('sync_runs')->where('sync_state_id', $state->id)
                ->where('status', 'CAPTURING')->lockForUpdate()->get();

            if ($open->count() > 1) {
                throw new RuntimeException('Lebih dari satu snapshot aktif pada scope. Review database.');
            }

            if ($restart) {
                // Retain abandoned observations as history; restart only cursor/run metadata.
                $this->table('sync_runs')->where('sync_state_id', $state->id)
                    ->where('status', 'CAPTURING')->update([
                        'status' => 'ABANDONED', 'finished_at' => now(), 'updated_at' => now(),
                    ]);
                $this->table('sync_states')->where('id', $state->id)->update([
                    'next_page' => 1, 'completed_at' => null, 'last_page_hash' => null, 'updated_at' => now(),
                ]);
                return $this->create($state, $start, $end, $limit);
            }

            if ($state->completed_at !== null) {
                if ($open->isNotEmpty()) {
                    throw new RuntimeException('Snapshot aktif tetapi cursor COMPLETED. Gunakan restart terkontrol.');
                }
                return null;
            }

            if ($open->isNotEmpty()) {
                $run = $open->first();
                if ((int) $run->page_limit !== $limit
                    || (int) $run->next_page !== (int) $state->next_page
                    || $run->scope !== $scope) {
                    throw new RuntimeException('Cursor/limit snapshot tidak konsisten. Review, atau --restart untuk scan penuh.');
                }

                $last = $this->table('sync_run_pages')->where('run_id', $run->id)
                    ->orderByDesc('page')->first();
                if (($last ? (int) $last->page + 1 : 1) !== (int) $state->next_page
                    || ($last && $last->page_hash !== $state->last_page_hash)) {
                    throw new RuntimeException('Riwayat halaman snapshot tidak cocok dengan cursor.');
                }
                return (int) $run->id;
            }

            if ((int) $state->next_page !== 1) {
                throw new RuntimeException(
                    'Scope legacy masih parsial dan tidak memiliki riwayat snapshot. Jalankan --from='
                    . $start . ' --to=' . $end . ' --restart --pages=1 untuk memulai scan terlacak.'
                );
            }

            return $this->create($state, $start, $end, $limit);
        });
    }

    private function create(object $state, string $start, string $end, int $limit): int
    {
        return (int) $this->table('sync_runs')->insertGetId([
            'sync_state_id' => $state->id, 'scope' => $start . ':' . $end,
            'start_date' => $start, 'end_date' => $end, 'page_limit' => $limit,
            'status' => 'CAPTURING', 'next_page' => 1, 'rows_received' => 0,
            'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Capture successfully imported page in the SAME DB transaction as raw/items/stocks/cursor.
     * Failed page rolls everything back. Each position is recorded, even identical payloads.
     */
    public function recordPage(int $runId, int $page, string $hash, array $rawIds, string $fetchedAt): void
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('recordPage harus berada di transaksi import.');
        }

        $run = $this->table('sync_runs')->where('id', $runId)->lockForUpdate()->first();
        if (!$run || $run->status !== 'CAPTURING' || (int) $run->next_page !== $page) {
            throw new RuntimeException('Snapshot tidak aktif atau halaman tidak sesuai.');
        }

        $state = $this->table('sync_states')->where('id', $run->sync_state_id)->lockForUpdate()->first();
        if (!$state || $state->completed_at !== null || (int) $state->next_page !== $page) {
            throw new RuntimeException('Cursor legacy tidak sesuai dengan snapshot.');
        }

        $received = count($rawIds);
        if ($received > (int) $run->page_limit) {
            throw new RuntimeException('Jumlah record melebihi limit API.');
        }
        if ($received > 0 && $this->table('sync_run_pages')->where('run_id', $runId)
            ->where('page_hash', $hash)->exists()) {
            throw new RuntimeException('Halaman identik pernah muncul pada snapshot ini. Review pagination.');
        }

        $pageId = $this->table('sync_run_pages')->insertGetId([
            'run_id' => $runId, 'page' => $page, 'rows_received' => $received,
            'page_hash' => $hash, 'fetched_at' => $fetchedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $observations = [];
        foreach (array_values($rawIds) as $index => $rawId) {
            $observations[] = [
                'run_page_id' => $pageId, 'row_position' => $index + 1, 'raw_id' => $rawId,
                'observed_at' => $fetchedAt, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        if ($observations !== []) {
            $this->table('sync_observations')->insert($observations);
        }

        $finished = $received < (int) $run->page_limit;
        $this->table('sync_runs')->where('id', $runId)->update([
            'next_page' => $page + 1,
            'rows_received' => (int) $run->rows_received + $received,
            'status' => $finished ? 'CAPTURED' : 'CAPTURING',
            'finished_at' => $finished ? now() : null,
            'updated_at' => now(),
        ]);
    }
}
