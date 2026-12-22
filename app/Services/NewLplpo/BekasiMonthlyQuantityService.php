<?php

namespace App\Services\NewLplpo;

use DateTimeImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Business reporting projection, never a replacement for effective lineage.
 * Month is derived from payload tanggal; no assertion about the API's actual service period.
 */
final class BekasiMonthlyQuantityService
{
    public const SOURCES = ['RUTIN', 'PROGRAM', 'JKN'];
    public const MEASURES = ['opening', 'received', 'available', 'used', 'closing'];

    public function __construct(private BekasiReportingDashboardService $reporting)
    {
    }

    public function runs()
    {
        return $this->reporting->runs();
    }

    public function period(object $run, ?string $month): array
    {
        $dates = explode(':', $run->scope);
        abort_unless(count($dates) === 2, 409, 'Scope effective run tidak valid.');
        [$first, $last] = $dates;
        // Same hard maximum as the structural reporting service.
        abort_unless((new DateTimeImmutable($first))->diff(new DateTimeImmutable($last))->days <= 731, 409);
        $periods = BekasiReportingPreviewRules::monthRanges($first, $last);
        $month = $month ?: substr($last, 0, 7);
        if (!isset($periods[$month])) {
            throw ValidationException::withMessages(['month' => 'Pilih bulan di dalam cakupan effective run.']);
        }
        $p = $periods[$month];
        $p['partial'] = $p['from'] !== $month . '-01'
            || $p['to'] !== (new DateTimeImmutable($month . '-01'))->modify('last day of this month')->format('Y-m-d');
        return ['month' => $month, 'period' => $p, 'months' => $periods];
    }

    public function dataset(object $run, array $period, array $access): array
    {
        // scan() fully validates structure, membership, mapping and flags; it returns
        // already masked quantities. Pass the authorized facility, never request input.
        $data = $this->reporting->scan((int) $run->id, [
            'from' => $period['from'], 'to' => $period['to'], 'faskes' => $access['selected'],
        ]);
        $codes = $access['selected'] !== '' ? [$access['selected']]
            : $access['masters']->keys()->map(fn ($v) => (string) $v)->all();
        return $this->monthlyRows($data['rows'], $codes);
    }

    /**
     * One monthly row per master+drug/satuan. Multiple candidates/reports/ED for
     * the same drug in a month are withheld; no arbitrary first/last or max.
     * Invalid mappings never expose their data to a facility account. An invalid
     * sibling still blocks the group, before filtering for authorized display.
     */
    public function monthlyRows(array $candidates, array $allowedCodes): array
    {
        $allowed = array_fill_keys($allowedCodes, true);
        $groups = [];
        foreach ($candidates as $r) {
            if ($r['master'] === null || !isset($allowed[$r['master']])) {
                continue;
            }
            $key = $r['master'] . ':' . $r['obat_id'] . ':' . substr($r['tanggal'], 0, 7);
            $groups[$key][] = $r;
        }
        $out = [];
        foreach ($groups as $members) {
            $valid = array_values(array_filter($members, fn ($r) => $r['mapping_ok']));
            // Never disclose names or values from a now-invalid assignment.
            if ($valid === []) {
                continue;
            }
            $r = $valid[0];
            $show = count($members) === 1 && $r['preview'];
            $measures = [];
            foreach (self::SOURCES as $source) {
                $suffix = strtolower($source);
                $opening = $show ? $r['quantities']['stok_awal_' . $suffix] : null;
                $received = $show ? $r['quantities'][$source === 'RUTIN' ? 'penerimaan_rutin_pkd' : 'penerimaan_' . $suffix] : null;
                $used = $show ? $r['quantities']['penggunaan_' . $suffix] : null;
                $measures[$source] = [
                    'opening' => $opening,
                    'received' => $received,
                    'available' => BekasiQuantityMath::strictSum([$opening, $received]),
                    'used' => $used,
                    'closing' => $show ? $r['quantities']['sisa_' . $suffix] : null,
                ];
            }
            foreach (self::MEASURES as $field) {
                $measures['ALL'][$field] = BekasiQuantityMath::strictSum(array_map(
                    fn ($source) => $measures[$source][$field], self::SOURCES
                ));
            }
            $out[] = [
                'master' => $r['master'], 'nama_pkm' => $r['nama_pkm'],
                'month' => substr($r['tanggal'], 0, 7), 'obat_id' => $r['obat_id'],
                'kode_kfa' => $r['kode_kfa'], 'nama_obat' => $r['nama_obat'], 'satuan' => $r['satuan'],
                'nomor_lplpo' => $show ? $r['nomor_lplpo'] : null,
                'tanggal' => $show ? $r['tanggal'] : null,
                'expired_date' => $show ? $r['expired_date'] : null,
                'preview' => $show,
                'status' => $show ? 'PREVIEW' : 'REVIEW',
                'reason' => $show ? null : (count($members) > 1 ? 'Lebih dari satu kandidat/ED/laporan atau mapping berubah' : 'Data perlu verifikasi'),
                'values' => $measures,
                'stok_optimum' => $show ? $r['quantities']['stok_optimum'] : null,
                'permintaan' => $show ? $r['quantities']['permintaan'] : null,
            ];
        }
        usort($out, fn ($a, $b) => [$a['nama_pkm'], $a['nama_obat'], $a['obat_id']] <=> [$b['nama_pkm'], $b['nama_obat'], $b['obat_id']]);
        return $out;
    }

    /** Summarize one unit only. NULL is excluded, never treated as reported zero. */
    public function analytics(array $rows, string $unit, string $source): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r['satuan'] === $unit));
        $sets = [];
        foreach ($rows as $r) {
            $sets[$r['obat_id']][] = $r;
        }

        $drugs = [];
        foreach ($sets as $id => $members) {
            $r = $members[0];
            $values = [];
            $known = [];
            foreach (['used', 'received', 'closing', 'requested'] as $field) {
                $v = array_map(fn ($x) => $field === 'requested' ? $x['permintaan'] : $x['values'][$source][$field], $members);
                $values[$field] = BekasiQuantityMath::knownSum($v);
                $known[$field] = count(array_filter($v, fn ($x) => $x !== null));
            }
            $drugs[] = [
                'id' => $id, 'name' => $r['nama_obat'], 'kfa' => $r['kode_kfa'],
                'total_rows' => count($members), 'values' => $values, 'known' => $known,
            ];
        }

        $top = [];
        foreach (['used', 'received', 'closing', 'requested'] as $field) {
            $list = array_values(array_filter($drugs, fn ($r) => $r['values'][$field] !== null
                && BekasiQuantityMath::compare($r['values'][$field], '0') > 0));
            usort($list, fn ($a, $b) => BekasiQuantityMath::compare($b['values'][$field], $a['values'][$field])
                ?: strcmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']));
            $top[$field] = array_slice($list, 0, 10);
        }

        $totals = $counts = [];
        foreach (['used', 'received', 'closing', 'requested'] as $field) {
            $v = array_map(fn ($x) => $field === 'requested' ? $x['permintaan'] : $x['values'][$source][$field], $rows);
            $totals[$field] = BekasiQuantityMath::knownSum($v);
            $counts[$field] = count(array_filter($v, fn ($x) => $x !== null));
        }

        $bySource = [];
        foreach (self::SOURCES as $s) {
            // Same denominator for 3 sources: only rows with all usage components known.
            // This makes composition comparable even when some source values are NULL.
            $values = array_map(fn ($x) => $x['values'][$s]['used'],
                array_filter($rows, fn ($x) => $x['values']['ALL']['used'] !== null));
            $bySource[$s] = BekasiQuantityMath::knownSum($values);
        }

        $stockWatch = array_values(array_filter($rows, fn ($r) => $r['values'][$source]['closing'] !== null
            && BekasiQuantityMath::compare($r['values'][$source]['closing'], '0') <= 0));
        $zero = count(array_filter($stockWatch, fn ($r) => BekasiQuantityMath::compare($r['values'][$source]['closing'], '0') === 0));
        $negative = count($stockWatch) - $zero;
        usort($stockWatch, fn ($a, $b) => BekasiQuantityMath::compare($a['values'][$source]['closing'], $b['values'][$source]['closing']));

        return [
            'rows_count' => count($rows), 'drugs_count' => count($sets),
            'positive_usage_drugs' => count(array_filter($drugs, fn ($d) => $d['values']['used'] !== null
                && BekasiQuantityMath::compare($d['values']['used'], '0') > 0)),
            'preview_count' => count(array_filter($rows, fn ($r) => $r['preview'])),
            'totals' => $totals, 'counts' => $counts, 'top' => $top, 'by_source' => $bySource,
            'zero' => $zero, 'negative' => $negative, 'stock_watch' => array_slice($stockWatch, 0, 20),
            'drug_options' => $drugs,
        ];
    }
}
