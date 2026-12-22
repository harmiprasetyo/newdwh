<?php

namespace App\Services\NewLplpo;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Operational selection only. Audit screens keep their explicit run selector.
 * One source per calendar month; never aggregate overlapping captures.
 * Metadata eligibility is NOT an approval. The existing scan() still audits
 * structure, current mapping, lineage, flags and quantity ambiguity at read time.
 */
final class BekasiAutomaticDatasetSelector
{
    private const MAX_ROWS = 25000;
    private const MAX_SCOPE_DAYS = 731;
    public const MAX_TIMELINE_MONTHS = 24;

    /** Call only after BekasiReportingAccess::scope() succeeds. */
    public function catalog(): array
    {
        $runs = DB::table('bekasi_lplpo_effective_runs as e')
            ->join('bekasi_lplpo_sync_runs as t', 't.id', '=', 'e.snapshot_run_id')
            ->join('bekasi_lplpo_sync_runs as c', 'c.id', '=', 'e.compare_run_id')
            ->where('e.status', 'CANDIDATE')
            ->where('e.reporting_status', 'NOT_APPROVED')
            ->where('e.rule_version', BekasiEffectiveRules::VERSION)
            ->where('e.candidate_count', '<=', self::MAX_ROWS)
            ->where('e.occurrences', '<=', self::MAX_ROWS)
            ->where('t.status', 'CAPTURED')
            ->where('c.status', 'CAPTURED')
            ->whereNotNull('t.finished_at')
            ->whereNotNull('c.finished_at')
            ->whereColumn('e.scope', 't.scope')
            ->whereColumn('e.scope', 'c.scope')
            ->whereColumn('t.start_date', 'c.start_date')
            ->whereColumn('t.end_date', 'c.end_date')
            ->get([
                'e.id', 'e.scope', 'e.snapshot_run_id', 'e.compare_run_id',
                'e.summary', 'e.built_at', 't.start_date', 't.end_date',
                't.finished_at as captured_at',
            ]);

        return self::selectMonths($runs);
    }

    /**
     * Input rows from catalog() have passed SQL status/version/scope filters.
     * Rank within each month by covered days, then newest captured snapshot,
     * then target snapshot ID and effective run ID (deterministic ties).
     * Rebuilding a stale snapshot does not make the source data newer.
     */
    public static function selectMonths(iterable $runs): array
    {
        $months = [];
        foreach ($runs as $run) {
            $summary = json_decode((string) $run->summary, true);
            if (!is_array($summary) || ($summary['canonical_membership'] ?? null) !== 'YES') {
                continue;
            }
            $start = (string) $run->start_date;
            $end = (string) $run->end_date;

            if (!self::validDate($start) || !self::validDate($end)
                || $start > $end || $run->scope !== $start . ':' . $end
                || (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > self::MAX_SCOPE_DAYS
                || (int) $run->snapshot_run_id === (int) $run->compare_run_id) {
                continue;
            }

            foreach (BekasiReportingPreviewRules::monthRanges($start, $end) as $month => $period) {
                $first = $month . '-01';
                $last = (new DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
                $coverageDays = (new DateTimeImmutable($period['from']))
                    ->diff(new DateTimeImmutable($period['to']))->days + 1;

                $rank = [
                    $coverageDays, (string) $run->captured_at,
                    (int) $run->snapshot_run_id, (int) $run->id,
                ];
                if (isset($months[$month]) && $rank <= $months[$month]['rank']) {
                    continue;
                }
                $period['partial'] = $period['from'] !== $first || $period['to'] !== $last;
                $months[$month] = ['run' => $run, 'period' => $period, 'rank' => $rank];
            }
        }

        ksort($months, SORT_STRING);

        return $months;
    }

    private static function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function monthOptions(array $catalog): array
    {
        return array_map(static fn (array $entry): array => $entry['period'], $catalog);
    }

    /** Default range is the latest available 24 calendar months, at most. */
    public static function defaultFrom(array $catalog): ?string
    {
        if ($catalog === []) {
            return null;
        }
        $last = array_key_last($catalog);
        $earliest = (new DateTimeImmutable($last . '-01'))
            ->modify('-' . (self::MAX_TIMELINE_MONTHS - 1) . ' months')->format('Y-m');
        foreach (array_keys($catalog) as $month) {
            if ($month >= $earliest) {
                return $month;
            }
        }
        return $last;
    }

    /**
     * Complete calendar axis, including months with no eligible run. The caller
     * validates endpoints and limit; gaps are represented as unavailable, not 0.
     */
    public static function timeline(array $catalog, string $from, string $to): array
    {
        if (!self::validDate($from . '-01') || !self::validDate($to . '-01') || $from > $to) {
            throw new \InvalidArgumentException('Periode heatmap tidak valid.');
        }

        $out = [];
        $cursor = new DateTimeImmutable($from . '-01');
        while ($cursor->format('Y-m') <= $to) {
            $month = $cursor->format('Y-m');
            if (count($out) >= self::MAX_TIMELINE_MONTHS) {
                throw new \InvalidArgumentException('Rentang heatmap maksimal 24 bulan.');
            }
            $out[$month] = isset($catalog[$month])
                ? $catalog[$month]['period'] + ['run_id' => (int) $catalog[$month]['run']->id]
                : ['month' => $month, 'from' => null, 'to' => null, 'partial' => false, 'run_id' => null];
            $cursor = $cursor->modify('first day of next month');
        }
        return $out;
    }

    /**
     * Group selected months by run, allowing a single scan for a run even when
     * interleaved with months supplied by another run. Callers MUST discard
     * rows outside each group's explicit list of months.
     */
    public static function scanGroups(array $selected): array
    {
        $groups = [];
        foreach ($selected as $month => $period) {
            $id = $period['run_id'];
            if ($id === null) {
                continue;
            }
            if (!isset($groups[$id])) {
                $groups[$id] = ['from' => $period['from'], 'to' => $period['to'], 'months' => []];
            }
            $groups[$id]['from'] = min($groups[$id]['from'], $period['from']);
            $groups[$id]['to'] = max($groups[$id]['to'], $period['to']);
            $groups[$id]['months'][] = $month;
        }
        return $groups;
    }
    /**
     * Preserve all matching rows (including duplicates to be withheld by monthly
     * quality rules). Exclude any month not assigned to the current run.
     */
    public static function assignedCandidates(array $rows, array $months, array $drugIds): array
    {
        $assigned = array_fill_keys($months, true);
        $allowedDrugs = array_fill_keys(array_map('intval', $drugIds), true);

        return array_values(array_filter($rows,
            static fn (array $r): bool => isset(
                $assigned[substr($r['tanggal'], 0, 7)], $allowedDrugs[(int) $r['obat_id']]
            )));
    }
}
