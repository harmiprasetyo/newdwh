<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiQualityReviewService
{
    public const TYPES = [
        'ALIAS_DUPLICATE', 'REPEATED_PAYLOAD', 'SEMANTIC_DUPLICATE',
        'MULTIVARIANT', 'DIFFERENT_BATCH', 'SHARED_STOCK_VECTOR',
        'UNMAPPED', 'INVALID_MASTER', 'SNAPSHOT_CHANGE', 'MISSING_CANDIDATE',
    ];

    // Observations by a reviewer; none of these is a reporting approval.
    public const NOTE_TYPES = [
        'INVESTIGASI' => 'Sedang diperiksa',
        'KONFIRMASI_SIPO' => 'Perlu konfirmasi ke pengelola SIPO',
        'INDIKASI_ALIAS' => 'Indikasi alias sarana',
        'INDIKASI_VARIASI' => 'Indikasi variasi transaksi',
        'INDIKASI_BATCH' => 'Indikasi batch berbeda',
        'PERLU_MAPPING' => 'Perlu mapping master faskes',
        'BUKTI_DICATAT' => 'Bukti pemeriksaan dicatat',
    ];

    public const FIELDS = [
        'expired_date' => 'Tanggal kedaluwarsa',
        'stok_optimum' => 'Stok optimum',
        'permintaan' => 'Permintaan',
        'stok_awal_rutin' => 'Rutin · Stok awal',
        'penerimaan_rutin_pkd' => 'Rutin · Penerimaan PKD',
        'penggunaan_rutin' => 'Rutin · Penggunaan',
        'stok_awal_program' => 'Program · Stok awal',
        'penerimaan_program' => 'Program · Penerimaan',
        'penggunaan_program' => 'Program · Penggunaan',
        'stok_awal_jkn' => 'JKN · Stok awal',
        'penerimaan_jkn' => 'JKN · Penerimaan',
        'penggunaan_jkn' => 'JKN · Penggunaan',
    ];

    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    public function runs()
    {
        return $this->table('effective_runs')->orderByDesc('id')->get([
            'id', 'scope', 'snapshot_run_id', 'compare_run_id', 'built_at',
            'reporting_status',
        ]);
    }

    public function run(int $id): object
    {
        $run = $this->table('effective_runs')->where('id', $id)->first();
        abort_unless($run, 404, 'Effective run tidak ditemukan.');

        return $run;
    }

    public function overview(object $run): array
    {
        $byType = $this->table('quality_issues')->where('effective_run_id', $run->id)
            ->select('issue_code')->selectRaw('COUNT(*) AS total')
            ->groupBy('issue_code')->orderByDesc('total')->pluck('total', 'issue_code');

        $noted = $this->table('quality_review_notes')
            ->where('effective_run_id', $run->id)->distinct()->count('issue_id');
        $open = $this->table('quality_issues')->where('effective_run_id', $run->id)
            ->where('status', 'OPEN')->count();
        $summary = json_decode($run->summary, true, 512, JSON_THROW_ON_ERROR);

        return [
            'occurrences' => (int) $run->occurrences,
            'candidates' => (int) $run->candidate_count,
            'review_candidates' => (int) $run->review_count,
            'issue_count' => (int) $byType->sum(),
            'open_issues' => (int) $open,
            'noted_issues' => (int) $noted,
            'canonical_membership' => $summary['canonical_membership'] ?? '-',
            'by_type' => $byType,
        ];
    }

    private function issueQuery(int $runId)
    {
        return $this->table('quality_issues as q')
            ->leftJoin('bekasi_lplpo_effective_items as i', function ($join) {
                $join->on('i.id', '=', 'q.effective_item_id')
                    ->on('i.effective_run_id', '=', 'q.effective_run_id');
            })
            ->where('q.effective_run_id', $runId);
    }

    public function issues(int $runId, array $filters)
    {
        $notesExists = function ($q) {
            $q->selectRaw('1')->from('bekasi_lplpo_quality_review_notes as n')
                ->whereColumn('n.effective_run_id', 'q.effective_run_id')
                ->whereColumn('n.issue_id', 'q.id');
        };

        $query = $this->issueQuery($runId);
        if (!empty($filters['type'])) {
            $query->where('q.issue_code', $filters['type']);
        }
        if (!empty($filters['q'])) {
            $search = '%' . $filters['q'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('i.nama_pkm', 'like', $search)
                    ->orWhere('i.nama_obat', 'like', $search)
                    ->orWhere('i.nomor_lplpo', 'like', $search)
                    ->orWhere('i.kodeMasterFaskes', 'like', $search)
                    ->orWhere(function ($missing) use ($search) {
                        $missing->whereNull('q.effective_item_id')->where('q.details', 'like', $search);
                    });
            });
        }
        if (($filters['notes'] ?? '') === 'with') {
            $query->whereExists($notesExists);
        } elseif (($filters['notes'] ?? '') === 'without') {
            $query->whereNotExists($notesExists);
        }

        return $query->select([
            'q.id', 'q.effective_item_id', 'q.issue_code', 'q.severity', 'q.status',
            'q.details', 'i.nama_pkm', 'i.nama_obat', 'i.nomor_lplpo',
            'i.expired_date', 'i.kodeMasterFaskes',
        ])->selectSub(function ($q) {
            $q->from('bekasi_lplpo_quality_review_notes as n')->selectRaw('COUNT(*)')
                ->whereColumn('n.effective_run_id', 'q.effective_run_id')
                ->whereColumn('n.issue_id', 'q.id');
        }, 'note_count')
            ->orderByRaw("CASE q.severity WHEN 'HIGH' THEN 0 ELSE 1 END")
            ->orderBy('q.id')->paginate(50)->appends($filters);
    }

    public function issue(int $runId, int $issueId): object
    {
        $issue = $this->table('quality_issues')
            ->where('effective_run_id', $runId)->where('id', $issueId)->first();
        abort_unless($issue, 404, 'Temuan tidak ditemukan pada effective run tersebut.');

        return $issue;
    }

    public function relatedItems(object $issue)
    {
        if ($issue->effective_item_id === null) {
            return collect();
        }
        $item = $this->table('effective_items')
            ->where('effective_run_id', $issue->effective_run_id)
            ->where('id', $issue->effective_item_id)->first();
        if (!$item) {
            throw new RuntimeException('Relasi kandidat tidak konsisten.');
        }

        // Match the same base identity, not merely a name or a shared stock vector.
        return $this->table('effective_items')
            ->where('effective_run_id', $issue->effective_run_id)
            ->where('facility_key', $item->facility_key)
            ->where('nomor_lplpo', $item->nomor_lplpo)
            ->where('tanggal', $item->tanggal)
            ->where('obat_id', $item->obat_id)
            ->orderBy('expired_date')->orderBy('canonical_item_hash')->orderBy('id')
            ->get();
    }

    public function groupIssues(int $runId, $items)
    {
        if ($items->isEmpty()) {
            return collect();
        }
        return $this->table('quality_issues')->where('effective_run_id', $runId)
            ->whereIn('effective_item_id', $items->pluck('id')->all())
            ->orderBy('effective_item_id')->orderBy('issue_code')
            ->get(['id', 'effective_item_id', 'issue_code', 'status'])->groupBy('effective_item_id');
    }

    /** Identify changed values across the displayed group without summing or converting to float. */
    public static function changedFields(iterable $items): array
    {
        $values = [];
        foreach ($items as $row) {
            foreach (self::FIELDS as $field => $label) {
                $value = $field === 'expired_date'
                    ? $row->{$field}
                    : BekasiEffectiveRules::decimal($row->{$field});
                $values[$field][json_encode($value, JSON_THROW_ON_ERROR)] = true;
            }
        }

        return array_keys(array_filter($values, fn ($set) => count($set) > 1));
    }

    public function members(object $issue, int $candidateId)
    {
        // The controller passes an ID from the issue's scoped comparison group.
        return $this->table('effective_item_members as m')
            ->join('bekasi_lplpo_sync_observations as o', 'o.id', '=', 'm.observation_id')
            ->join('bekasi_lplpo_sync_run_pages as p', 'p.id', '=', 'o.run_page_id')
            ->where('m.effective_run_id', $issue->effective_run_id)
            ->where('m.effective_item_id', $candidateId)
            ->orderBy('p.page')->orderBy('o.row_position')
            ->select([
                'm.id', 'm.raw_id', 'm.observation_id', 'm.kode_sarana', 'm.nama_pkm',
                'm.kodeMasterFaskes', 'm.mapping_status', 'p.page', 'o.row_position',
            ])->paginate(50, ['*'], 'member_page')->appends(['candidate' => $candidateId]);
    }

    public function raw(object $issue, int $memberId): object
    {
        $member = $this->table('effective_item_members as m')
            ->join('bekasi_lplpo_raw as raw', 'raw.id', '=', 'm.raw_id')
            ->where('m.effective_run_id', $issue->effective_run_id)
            ->where('m.id', $memberId)
            ->first(['m.effective_item_id', 'm.raw_id', 'raw.payload', 'raw.payload_hash']);
        // Raw can only be inspected from a candidate in the current issue's comparison group.
        abort_unless($member && $this->relatedItems($issue)->contains('id', $member->effective_item_id),
            404, 'Raw tidak ditemukan pada kelompok kandidat ini.');

        return $member;
    }

    public function notes(object $issue)
    {
        return $this->table('quality_review_notes')
            ->where('effective_run_id', $issue->effective_run_id)
            ->where('issue_id', $issue->id)->orderByDesc('id')
            ->paginate(20, ['*'], 'note_page');
    }

    /** Append evidence only; do not resolve the original issue or approve reporting. */
    public function addNote(int $runId, int $issueId, string $actor, array $data): int
    {
        return DB::transaction(function () use ($runId, $issueId, $actor, $data) {
            $run = $this->table('effective_runs')->where('id', $runId)->lockForUpdate()->first();
            abort_unless($run, 404);
            abort_unless($run->status === 'CANDIDATE' && $run->reporting_status === 'NOT_APPROVED',
                409, 'Catatan hanya dapat ditambah pada dataset kandidat.');
            $issue = $this->table('quality_issues')->where('effective_run_id', $runId)
                ->where('id', $issueId)->lockForUpdate()->first();
            abort_unless($issue, 404);
            abort_unless($issue->status === 'OPEN', 409, 'Temuan tidak lagi OPEN.');

            // Retries using the same form token do not create another note.
            $existing = $this->table('quality_review_notes')->where('issue_id', $issueId)
                ->where('request_token', $data['request_token'])->first();
            if ($existing) {
                abort_unless($existing->effective_run_id == $runId
                    && $existing->reviewer_key === $actor
                    && $existing->note_type === $data['note_type']
                    && $existing->note === $data['note'], 409, 'Token catatan telah digunakan.');
                return (int) $existing->id;
            }

            return (int) $this->table('quality_review_notes')->insertGetId([
                'effective_run_id' => $runId,
                'issue_id' => $issueId,
                'reviewer_key' => $actor,
                'note_type' => $data['note_type'],
                'note' => $data['note'],
                'request_token' => $data['request_token'],
                'created_at' => now(),
            ]);
        });
    }
}
