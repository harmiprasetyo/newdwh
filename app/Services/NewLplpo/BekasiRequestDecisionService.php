<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BekasiRequestDecisionService
{
    public function __construct(
        private BekasiRequestVariantService $variants,
        private BekasiEffectiveAuditService $effectiveAudit
    ) {
    }

    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    private function run(int $id, bool $lock = false): object
    {
        $query = $this->table('effective_runs')->where('id', $id);
        $run = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($run, 404, 'Effective run tidak ditemukan.');
        return $run;
    }

    private function events(int $runId, string $hash)
    {
        return $this->table('request_decisions')->where('effective_run_id', $runId)
            ->where('canonical_item_hash', $hash);
    }

    private function latest(int $runId, string $hash): ?object
    {
        return $this->events($runId, $hash)->orderByDesc('id')->first();
    }

    public function list(int $runId): array
    {
        $scan = $this->variants->scan($runId);
        $lastIds = $this->table('request_decisions')->where('effective_run_id', $runId)
            ->groupBy('canonical_item_hash')->selectRaw('MAX(id) AS id');

        $latest = $this->table('request_decisions')->where('effective_run_id', $runId)
            ->whereIn('id', $lastIds)->get()->keyBy('canonical_item_hash');
        $groups = [];
        foreach ($scan['groups'] as $group) {
            if ($group['pattern'] !== 'ZERO_VS_POSITIVE_PAIR') {
                continue;
            }
            $event = $latest->get($group['canonical_item_hash']);
            $group['latest'] = $event;
            $group['precheck'] = BekasiRequestDecisionPolicy::precheck($group, $scan['run']);
            // The list is a precheck, not a revalidation of existing decisions.
            $group['status'] = $event?->action === 'SELECT_ONE'
                ? 'SELECTED_RECHECK'
                : ($group['precheck'] ? 'PRECHECK_BLOCKED' : 'PENDING');
            $groups[] = $group;
        }

        $count = count(array_filter($groups, fn ($g) => $g['latest']?->action === 'SELECT_ONE'));
        return [
            'run' => $scan['run'], 'groups' => $groups,
            'recorded_selected' => $count,
            'precheck_blocked' => count(array_filter($groups, fn ($g) => $g['precheck'] !== [])),
            'other_patterns' => count($scan['groups']) - count($groups),
            'event_count' => (int) $this->table('request_decisions')->where('effective_run_id', $runId)->count(),
        ];
    }

    public function detail(int $runId, string $hash): array
    {
        return DB::transaction(function () use ($runId, $hash) {
            return $this->inspectGroup($this->run($runId), $hash, false);
        });
    }

    private function inspectGroup(object $run, string $hash, bool $lock): array
    {
        $itemsQuery = $this->table('effective_items')->where('effective_run_id', $run->id)
            ->where('canonical_item_hash', $hash)->orderBy('id');
        $items = ($lock ? $itemsQuery->lockForUpdate() : $itemsQuery)->get()->all();
        abort_unless(count($items) >= 2, 404, 'Kelompok variasi tidak ditemukan.');

        $group = BekasiRequestVariantClassifier::classify($items);
        $first = $items[0];
        $flags = $itemSnapshots = [];
        $integrity = true;
        $master = $first->kodeMasterFaskes === null ? null : (string) $first->kodeMasterFaskes;

        foreach ($items as $item) {
            $itemFlags = json_decode($item->flags, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($itemFlags) || !array_is_list($itemFlags)) {
                throw new RuntimeException('Flag kandidat tidak valid.');
            }
            sort($itemFlags);
            $flags = array_merge($flags, $itemFlags);
            $quantities = [];
            foreach (array_merge(['permintaan'], BekasiRequestVariantClassifier::FIXED_FIELDS) as $field) {
                $quantities[$field] = $item->{$field};
            }
            $keys = BekasiEffectiveRules::makeKeys(
                $item->facility_key, $item->nomor_lplpo, $item->tanggal, (int) $item->obat_id,
                $item->expired_date, $quantities
            );
            $integrity = $integrity && $keys['canonical_item_hash'] === $item->canonical_item_hash
                && $keys['transaction_hash'] === $item->transaction_hash
                && in_array('MULTIVARIANT', $itemFlags, true)
                && (int) $item->variant_count === count($items)
                && $item->kodeMasterFaskes === $first->kodeMasterFaskes;
            $itemSnapshots[] = [
                'id' => (int) $item->id,
                'canonical_item_hash' => $item->canonical_item_hash,
                'transaction_hash' => $item->transaction_hash,
                'facility_key' => $item->facility_key,
                'nomor_lplpo' => $item->nomor_lplpo,
                'tanggal' => $item->tanggal,
                'obat_id' => (int) $item->obat_id,
                'expired_date' => $item->expired_date,
                'master' => $item->kodeMasterFaskes,
                'quantities' => $keys['quantities'],
                'flags' => $itemFlags,
                'representative_raw_id' => (int) $item->representative_raw_id,
                'occurrence_count' => (int) $item->occurrence_count,
                'compare_occurrence_count' => (int) $item->compare_occurrence_count,
                'distinct_raw_count' => (int) $item->distinct_raw_count,
                'source_identity_count' => (int) $item->source_identity_count,
                'variant_count' => (int) $item->variant_count,
            ];
        }
        $flags = array_values(array_unique($flags));
        sort($flags);
        $group += [
            'flags' => $flags,
            'mapping_status' => in_array('INVALID_MASTER', $flags, true) ? 'INVALID_MASTER'
                : (($master === null || in_array('UNMAPPED', $flags, true)) ? 'UNMAPPED' : 'MAPPED'),
        ];
        $blockers = BekasiRequestDecisionPolicy::precheck($group, $run);
        if (!$integrity) {
            $blockers[] = 'CANDIDATE_INTEGRITY_FAILED';
        }

        // Never select across an additional ED/canonical group in the same base identity.
        $otherBatch = $this->table('effective_items')->where('effective_run_id', $run->id)
            ->where('facility_key', $first->facility_key)->where('nomor_lplpo', $first->nomor_lplpo)
            ->where('tanggal', $first->tanggal)->where('obat_id', $first->obat_id)
            ->where('canonical_item_hash', '!=', $hash)->exists();
        if ($otherBatch) {
            $blockers[] = 'DIFFERENT_BATCH';
        }

        $ids = array_column($itemSnapshots, 'id');
        $membersQuery = $this->table('effective_item_members')->where('effective_run_id', $run->id)
            ->whereIn('effective_item_id', $ids)->orderBy('id');
        $members = ($lock ? $membersQuery->lockForUpdate() : $membersQuery)->get([
            'id', 'effective_item_id', 'observation_id', 'raw_id', 'faskes_id', 'kodeMasterFaskes', 'mapping_status',
        ]);
        $faskesQuery = $this->table('faskes')->whereIn('id', $members->pluck('faskes_id')->unique()->values()->all())
            ->orderBy('id');
        $faskes = ($lock ? $faskesQuery->lockForUpdate() : $faskesQuery)->get(['id', 'kodeMasterFaskes'])->keyBy('id');
        $masterQuery = DB::table('master_faskes')->where('kodeFaskes', $master)
            ->where('kodeKabupaten', '3275')->where('typeFaskes', 1);
        $masterRows = $master === null ? collect() : ($lock ? $masterQuery->lockForUpdate() : $masterQuery)->get(['kodeFaskes']);
        $mappingOk = $master !== null && $masterRows->count() === 1 && $first->facility_key === 'MASTER:' . $master;
        $memberSnapshots = [];
        foreach ($members as $member) {
            $current = $faskes->get($member->faskes_id);
            if (!$current || $member->mapping_status !== 'MAPPED'
                || (string) $member->kodeMasterFaskes !== $master
                || (string) $current->kodeMasterFaskes !== $master) {
                $mappingOk = false;
            }
            $memberSnapshots[] = [
                'id' => (int) $member->id, 'item' => (int) $member->effective_item_id,
                'observation' => (int) $member->observation_id, 'raw' => (int) $member->raw_id,
                'faskes' => (int) $member->faskes_id,
                'master_at_build' => $member->kodeMasterFaskes,
                'mapping_at_build' => $member->mapping_status,
                'current_master' => $current?->kodeMasterFaskes,
            ];
        }
        if (!$mappingOk) {
            $blockers[] = 'CURRENT_MAPPING_INVALID_OR_CHANGED';
        }
        foreach ($items as $item) {
            $linked = $members->where('effective_item_id', $item->id);
            if ($linked->count() !== (int) $item->occurrence_count
                || !$linked->contains('raw_id', $item->representative_raw_id)) {
                $blockers[] = 'LINEAGE_INTEGRITY_FAILED';
            }
        }

        $blockers = array_values(array_unique($blockers));
        sort($blockers);
        $snapshot = [
            'run_id' => (int) $run->id, 'build_hash' => $run->build_hash,
            'policy' => BekasiRequestDecisionPolicy::VERSION,
            'items' => $itemSnapshots, 'members' => $memberSnapshots,
        ];
        $fingerprint = BekasiRequestDecisionPolicy::fingerprint($snapshot);
        $latest = $this->latest((int) $run->id, $hash);
        $active = $latest?->action === 'SELECT_ONE';
        $selected = $active ? BekasiRequestDecisionPolicy::chosen($group['requests'], (int) $latest->chosen_item_id) : null;
        $stale = $active && ($blockers !== [] || !$selected
            || $latest->group_fingerprint !== $fingerprint
            || BekasiEffectiveRules::decimal($latest->chosen_request) !== $selected['value']);

        $issueIds = $this->table('quality_issues')->where('effective_run_id', $run->id)
            ->whereIn('effective_item_id', $ids)->where('issue_code', 'MULTIVARIANT')
            ->pluck('id', 'effective_item_id');

        return [
            'run' => $run, 'hash' => $hash, 'group' => $group, 'items' => $items,
            'blockers' => $blockers, 'fingerprint' => $fingerprint, 'snapshot' => $snapshot,
            'latest' => $latest, 'active' => $active, 'stale' => $stale, 'issue_ids' => $issueIds,
            'status' => $active ? ($stale ? 'STALE' : 'SELECTED') : ($blockers ? 'BLOCKED' : 'PENDING'),
        ];
    }

    public function history(int $runId, string $hash)
    {
        return $this->events($runId, $hash)->orderByDesc('id')->paginate(20, ['*'], 'history_page');
    }

    /** Append one event. No update to effective items, quality issues or reporting status. */
    public function record(int $runId, string $hash, string $actor, array $data): array
    {
        return DB::transaction(function () use ($runId, $hash, $actor, $data) {
            // Serializes decision writes for this run, including duplicate submissions.
            $run = $this->run($runId, true);
            abort_unless($run->status === 'CANDIDATE' && $run->reporting_status === 'NOT_APPROVED',
                409, 'Dataset tidak dapat menerima keputusan baru.');
            $requestedItem = $data['action'] === 'SELECT_ONE' ? (int) $data['candidate_id'] : null;
            $previous = (int) $data['expected_previous_id'];
            $old = $this->events($runId, $hash)->where('request_token', $data['request_token'])->first();
            if ($old) {
                abort_unless($old->reviewer_key === $actor && $old->action === $data['action']
                    && ($old->chosen_item_id === null ? null : (int) $old->chosen_item_id) === $requestedItem
                    && (int) ($old->previous_decision_id ?? 0) === $previous
                    && $old->group_fingerprint === $data['fingerprint']
                    && $old->reason === $data['reason'] && $old->evidence_ref === $data['evidence_ref'],
                    409, 'Token sebelumnya dipakai untuk keputusan berbeda.');
                return ['id' => (int) $old->id, 'reused' => true];
            }

            $detail = $this->inspectGroup($run, $hash, true);
            $latest = $detail['latest'];
            abort_unless((int) ($latest?->id ?? 0) === $previous, 409, 'Keputusan berubah. Muat ulang halaman.');
            abort_unless(hash_equals($detail['fingerprint'], $data['fingerprint']), 409, 'Isi kelompok/mapping berubah. Muat ulang halaman.');
            abort_unless(BekasiRequestDecisionPolicy::canTransition($latest?->action, $data['action']),
                409, 'Transisi keputusan tidak valid. Batalkan keputusan aktif terlebih dahulu.');

            $chosen = null;
            if ($data['action'] === 'SELECT_ONE') {
                abort_unless($detail['blockers'] === [], 409, 'Kelompok diblokir: ' . implode(', ', $detail['blockers']));
                $verify = $this->effectiveAudit->verify($runId);
                abort_unless($verify['verification'] === 'PASSED', 409, 'Verifikasi struktural effective run gagal.');
                $chosen = BekasiRequestDecisionPolicy::chosen($detail['group']['requests'], $requestedItem);
                abort_unless($chosen !== null, 422, 'Kandidat bukan anggota kelompok ini.');
            }
            // A REVOKE remains possible on a blocked/stale group; no stock value is restored or changed.
            $id = $this->table('request_decisions')->insertGetId([
                'effective_run_id' => $runId,
                'canonical_item_hash' => $hash,
                'action' => $data['action'],
                'chosen_item_id' => $chosen['id'] ?? null,
                'chosen_request' => $chosen['value'] ?? null,
                'previous_decision_id' => $latest?->id,
                'group_fingerprint' => $detail['fingerprint'],
                'rule_version' => BekasiRequestDecisionPolicy::VERSION,
                'candidate_snapshot' => BekasiEffectiveRules::json($detail['snapshot']),
                'reviewer_key' => $actor,
                'evidence_ref' => $data['evidence_ref'],
                'reason' => $data['reason'],
                'request_token' => $data['request_token'],
                'created_at' => now(),
            ]);
            return ['id' => (int) $id, 'reused' => false];
        }, 3);
    }

    private function validStoredEvidence(object $event): bool
    {
        try {
            $snapshot = json_decode($event->candidate_snapshot, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($snapshot) || ($snapshot['run_id'] ?? null) !== (int) $event->effective_run_id
                || ($snapshot['policy'] ?? null) !== $event->rule_version
                || !is_array($snapshot['items'] ?? null)
                || BekasiRequestDecisionPolicy::fingerprint($snapshot) !== $event->group_fingerprint) {
                return false;
            }
            $matches = 0;
            foreach ($snapshot['items'] as $item) {
                if (($item['canonical_item_hash'] ?? null) !== $event->canonical_item_hash) {
                    return false;
                }
                if ($event->action === 'SELECT_ONE'
                    && ($item['id'] ?? null) === (int) $event->chosen_item_id
                    && $event->chosen_request !== null
                    && ($item['quantities']['permintaan'] ?? null) === BekasiEffectiveRules::decimal($event->chosen_request)) {
                    $matches++;
                }
            }
            return $event->action === 'REVOKE' || ($event->action === 'SELECT_ONE' && $matches === 1);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function audit(int $runId): array
    {
        return DB::transaction(function () use ($runId) {
            $data = $this->list($runId);
            if (count($data['groups']) > 500) {
                throw new RuntimeException('Audit penuh dibatasi 500 kelompok. Gunakan review per kelompok.');
            }
            $events = $this->table('request_decisions')->where('effective_run_id', $runId)
                ->orderBy('id')->get()->groupBy('canonical_item_hash');
            $known = array_column($data['groups'], 'canonical_item_hash');
            $orphan = $events->keys()->diff($known)->count();
            $badChain = 0;
            $badEvidence = 0;
            foreach ($events as $chain) {
                $prev = null;
                foreach ($chain as $event) {
                    if ((int) ($event->previous_decision_id ?? 0) !== (int) ($prev?->id ?? 0)
                        || !BekasiRequestDecisionPolicy::canTransition($prev?->action, $event->action)
                        || ($event->action === 'SELECT_ONE' && ($event->chosen_item_id === null || $event->chosen_request === null))
                        || ($event->action === 'REVOKE' && ($event->chosen_item_id !== null || $event->chosen_request !== null))) {
                        $badChain++;
                    }
                    $badEvidence += (int) !$this->validStoredEvidence($event);
                    $prev = $event;
                }
            }
            $summary = [
                'effective_run_id' => $runId, 'zero_positive_groups' => count($data['groups']),
                'other_patterns_out_of_scope' => $data['other_patterns'],
                'pending' => 0, 'blocked' => 0, 'selected' => 0, 'stale' => 0,
                'decision_events' => $data['event_count'], 'invalid_event_chain' => $badChain,
                'event_groups_out_of_scope' => $orphan,
                'invalid_event_evidence' => $badEvidence,
                'effective_structure' => $this->effectiveAudit->verify($runId)['verification'],
                'reporting_status' => $data['run']->reporting_status,
            ];
            $rows = [];
            foreach ($data['groups'] as $g) {
                $d = $this->inspectGroup($data['run'], $g['canonical_item_hash'], false);
                $summary[strtolower($d['status'])]++;
                $rows[] = [
                    $g['nama_pkm'], $g['nama_obat'], $d['status'],
                    $d['active'] ? $d['latest']->chosen_item_id : '-',
                    $d['active'] ? $d['latest']->chosen_request : '-',
                    implode(', ', $d['blockers']) ?: '-',
                ];
            }
            $summary['verification'] = $badChain === 0 && $badEvidence === 0 && $orphan === 0 && $summary['stale'] === 0
                && $summary['effective_structure'] === 'PASSED' ? 'PASSED' : 'NEEDS_REVIEW';
            return ['summary' => $summary, 'rows' => $rows];
        });
    }
}
