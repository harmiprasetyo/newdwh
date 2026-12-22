<?php

namespace App\Services\NewLplpo;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Read-only city essential settings joined to already-masked monthly quantities.
 * Operational matrix uses one effective run per month. Never query accumulated raw/items/stocks.
 */
final class BekasiEssentialHeatmapService
{
    public const TABLE = 'bekasi_lplpo_stok_esensial_kota';
    public const PER_PAGE = 25;

    public function __construct(
        private BekasiMonthlyQuantityService $monthly,
        private BekasiReportingDashboardService $reporting
    ) {
    }

    public function runs()
    {
        return $this->monthly->runs();
    }

    public function masterReady(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public static function monthLabel(string $month): string
    {
        $names = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return $names[(int) substr($month, 5, 2) - 1] . ' ' . substr($month, 0, 4);
    }

    public function periods(object $run, bool $timeline, array $filters): array
    {
        // Reuse existing scope validation and monthly clipping (731 days limit).
        $base = $this->monthly->period($run, null);
        $available = $base['months'];
        $keys = array_keys($available);
        $first = $keys[0];
        $last = $keys[count($keys) - 1];

        $from = $timeline ? ($filters['from_month'] ?? $first) : ($filters['month'] ?? $last);
        $to = $timeline ? ($filters['to_month'] ?? $last) : $from;

        if (!isset($available[$from], $available[$to]) || $from > $to) {
            throw ValidationException::withMessages([
                'month' => 'Pilih periode berurutan di dalam cakupan dataset terpilih.',
            ]);
        }

        $selected = array_filter($available,
            fn ($key) => $key >= $from && $key <= $to, ARRAY_FILTER_USE_KEY);

        foreach ($selected as $key => &$period) {
            $period['label'] = self::monthLabel($key);
            $period['partial'] = $period['from'] !== $key . '-01'
                || $period['to'] !== (new DateTimeImmutable($key . '-01'))->modify('last day of this month')->format('Y-m-d');
        }
        unset($period);

        return ['available' => $available, 'selected' => $selected, 'from' => $from, 'to' => $to,
            'date_from' => $selected[$from]['from'], 'date_to' => $selected[$to]['to']];
    }

    /** Operational period axis from the shared automatic catalog. */
    public function automaticPeriods(array $catalog, bool $timeline, array $filters): array
    {
        $available = BekasiAutomaticDatasetSelector::monthOptions($catalog);
        $last = array_key_last($catalog);
        $from = $timeline
            ? ($filters['from_month'] ?? BekasiAutomaticDatasetSelector::defaultFrom($catalog))
            : ($filters['month'] ?? $last);
        $to = $timeline ? ($filters['to_month'] ?? $last) : $from;

        // Controller calls this only with a non-empty catalog. Explicit gaps
        // remain visible and never switch to a different requested month.
        abort_unless($from <= $to, 422, 'Bulan akhir harus sama atau setelah bulan mulai.');
        try {
            $selected = BekasiAutomaticDatasetSelector::timeline($catalog, $from, $to);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        $covered = $partials = 0;
        $dateFrom = $dateTo = null;
        foreach ($selected as $month => &$period) {
            $period['label'] = self::monthLabel($month);
            if ($period['run_id'] !== null) {
                $covered++;
                $partials += (int) $period['partial'];
                $dateFrom ??= $period['from'];
                $dateTo = $period['to'];
            }
        }
        unset($period);

        return [
            'available' => $available, 'selected' => $selected,
            'from' => $from, 'to' => $to, 'date_from' => $dateFrom, 'date_to' => $dateTo,
            'covered_count' => $covered, 'partial_count' => $partials,
            'missing_count' => count($selected) - $covered,
        ];
    }

    public function columns(array $access, array $periods): array
    {
        $columns = [];
        if ($access['locked']) {
            // Scope() has validated a single assigned current master faskes.
            foreach ($periods['selected'] as $month => $period) {
                $columns[] = ['master' => $access['selected'], 'month' => $month,
                    'label' => $period['label'], 'partial' => $period['partial'],
                    'available' => !array_key_exists('run_id', $period) || $period['run_id'] !== null];
            }
        } else {
            $month = $periods['from'];
            foreach ($access['masters'] as $master) {
                $code = (string) $master->kodeFaskes;
                if ($access['selected'] !== '' && $access['selected'] !== $code) {
                    continue;
                }
                $columns[] = ['master' => $code, 'month' => $month,
                    'label' => $master->namaFaskes, 'partial' => $periods['selected'][$month]['partial'],
                    'available' => !array_key_exists('run_id', $periods['selected'][$month])
                        || $periods['selected'][$month]['run_id'] !== null];
            }
        }

        return $columns;
    }

    /**
     * Annual master keys include every essential drug even if it has no SIPO data.
     * A drug is shown for at least one selected year; other years get NOT_ESSENTIAL.
     */
    public function drugs(array $periods, string $search): array
    {
        $years = [];
        foreach (array_keys($periods['selected']) as $month) {
            $years[] = (int) substr($month, 0, 4);
        }
        $query = DB::table(self::TABLE . ' as e')
            ->join('bekasi_lplpo_obat as o', 'o.id', '=', 'e.obat_id')
            ->join('bekasi_lplpo_satuan as u', 'u.id', '=', 'o.satuan_id')
            ->whereIn('e.tahun', array_unique($years))
            ->where('e.obat_esensial', 1);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where('o.nama_obat', 'like', $like)
                    ->orWhere('o.kode_obat_kfa', 'like', $like)
                    ->orWhere('u.nama_satuan', 'like', $like);
            });
        }

        $rows = $query->orderBy('o.nama_obat')->orderBy('u.nama_satuan')
            ->orderBy('e.obat_id')->orderBy('e.tahun')
            ->get(['e.obat_id', 'e.tahun', 'e.stok_minimal', 'e.stok_optimum',
                'o.nama_obat', 'o.kode_obat_kfa', 'u.nama_satuan']);

        $drugs = [];
        foreach ($rows as $r) {
            $id = (int) $r->obat_id;
            $drugs[$id] ??= [
                'obat_id' => $id, 'name' => $r->nama_obat,
                'kfa' => $r->kode_obat_kfa, 'unit' => $r->nama_satuan, 'settings' => [],
            ];
            $drugs[$id]['settings'][(int) $r->tahun] = [
                'minimum' => (string) $r->stok_minimal, 'optimum' => (string) $r->stok_optimum,
            ];
        }

        return array_values($drugs);
    }

    private static function rowKey(string $master, string $month, int $drug): string
    {
        return $master . ':' . $month . ':' . $drug;
    }

    public function quantities(object $run, array $periods, array $access): array
    {
        $codes = $access['selected'] !== '' ? [$access['selected']]
            : $access['masters']->keys()->map(fn ($code) => (string) $code)->all();

        if ($codes === []) {
            return [];
        }

        // One audit/scan for the entire selected date range, not one query per cell or month.
        // scan() applies all effective candidate/mapping/lineage rules and masks quantities.
        $data = $this->reporting->scan((int) $run->id, [
            'from' => $periods['date_from'], 'to' => $periods['date_to'],
            'faskes' => $access['selected'],
        ]);

        return self::keyMonthlyRows($this->monthly->monthlyRows($data['rows'], $codes));
    }

    /**
     * Scan each selected run once, then KEEP ONLY the months assigned to it.
     * A run that fails scan() stops the request (no silent fallback).
     * Each master/obat/month has exactly one source, even for overlapping runs.
     */
    public function automaticQuantities(array $periods, array $access, array $drugIds): array
    {
        $codes = $access['selected'] !== '' ? [$access['selected']]
            : $access['masters']->keys()->map(fn ($code) => (string) $code)->all();
        if ($codes === [] || $drugIds === []) {
            return [];
        }

        $rows = [];
        foreach (BekasiAutomaticDatasetSelector::scanGroups($periods['selected']) as $id => $group) {
            $data = $this->reporting->scan((int) $id, [
                'from' => $group['from'], 'to' => $group['to'],
                'faskes' => $access['selected'],
            ]);
            // Filter before monthly grouping; exclude all other run/month pairs.
            $candidates = BekasiAutomaticDatasetSelector::assignedCandidates(
                $data['rows'], $group['months'], $drugIds
            );
            foreach ($this->monthly->monthlyRows($candidates, $codes) as $row) {
                $rows[] = $row;
            }
            unset($data, $candidates);
        }

        return self::keyMonthlyRows($rows);
    }

    public static function keyMonthlyRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $key = self::rowKey((string) $row['master'], $row['month'], (int) $row['obat_id']);
            if (isset($out[$key])) {
                // Extra protection against accidental duplicate monthly rows.
                $out[$key]['preview'] = false;
                $out[$key]['values'] = [];
            } else {
                $out[$key] = $row;
            }
        }

        return $out;
    }

    public static function cells(array $drug, array $columns, array $quantities): array
    {
        $cells = [];
        foreach ($columns as $column) {
            $year = (int) substr($column['month'], 0, 4);
            $monthly = $quantities[self::rowKey($column['master'], $column['month'], $drug['obat_id'])] ?? null;
            $cells[] = BekasiEssentialHeatmapRules::cell($drug['settings'][$year] ?? null, $monthly, $drug['unit']);
        }

        return $cells;
    }

    public static function matrix(array $drugs, array $columns, array $quantities): array
    {
        $rows = [];
        $counts = array_fill_keys(array_keys(BekasiEssentialHeatmapRules::LABELS), 0);

        foreach ($drugs as $drug) {
            $cells = self::cells($drug, $columns, $quantities);
            foreach ($cells as $cell) {
                $counts[$cell['status']]++;
            }
            $rows[] = $drug + ['cells' => $cells];
        }

        return compact('rows', 'counts');
    }
}
