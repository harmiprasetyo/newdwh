<?php

namespace App\Services\NewLplpo;

use DateTimeImmutable;

final class BekasiReportingPreviewRules
{
    public const VERSION = '1.0.3-preview.1';
    public const PROVINCE = '32';
    public const CITY = '3275';
    public const MAPPING_REVIEW = '__MAPPING_REVIEW__';

    public const QUANTITIES = [
        'stok_optimum' => 'Stok optimum',
        'permintaan' => 'Permintaan',
        'stok_awal_rutin' => 'Stok awal rutin',
        'penerimaan_rutin_pkd' => 'Penerimaan rutin (PKD)',
        'penggunaan_rutin' => 'Penggunaan rutin',
        'sisa_rutin' => 'Sisa rutin terhitung',
        'stok_awal_program' => 'Stok awal program',
        'penerimaan_program' => 'Penerimaan program',
        'penggunaan_program' => 'Penggunaan program',
        'sisa_program' => 'Sisa program terhitung',
        'stok_awal_jkn' => 'Stok awal JKN',
        'penerimaan_jkn' => 'Penerimaan JKN',
        'penggunaan_jkn' => 'Penggunaan JKN',
        'sisa_jkn' => 'Sisa JKN terhitung',
    ];

    public static function reportKey(object $item): string
    {
        return BekasiEffectiveRules::hash([$item->facility_key, $item->nomor_lplpo, $item->tanggal]);
    }

    public static function baseKey(object $item): string
    {
        return BekasiEffectiveRules::hash([
            $item->facility_key, $item->nomor_lplpo, $item->tanggal, (int) $item->obat_id,
        ]);
    }

    /**
     * In this preview, not even one flagged sibling of a report/drug base
     * is allowed into quantities. Decisions in other modules are not approvals.
     */
    public static function blockers(
        array $own, int $baseCandidateCount, bool $stable, bool $anySiblingBlocked
    ): array {
        if (!$stable) {
            $own[] = 'SNAPSHOT_NOT_STABLE';
        }
        if ($baseCandidateCount !== 1) {
            $own[] = 'MULTIPLE_CANDIDATES_OR_EXPIRIES';
        }
        if ($anySiblingBlocked) {
            $own[] = 'BASE_REQUIRES_REVIEW';
        }
        $own = array_values(array_unique($own));
        sort($own, SORT_STRING);
        return $own;
    }

    public static function quantities(object $item, bool $preview): array
    {
        $out = [];
        foreach (self::QUANTITIES as $field => $label) {
            $out[$field] = $preview ? $item->{$field} : null;
        }
        return $out;
    }

    /** Month boundaries are clipped to the selected captured date range. */
    public static function monthRanges(string $start, string $end): array
    {
        $cursor = new DateTimeImmutable(substr($start, 0, 7) . '-01');
        $out = [];
        while ($cursor->format('Y-m-d') <= $end) {
            $first = $cursor->format('Y-m-d');
            $last = $cursor->modify('last day of this month')->format('Y-m-d');
            $month = $cursor->format('Y-m');
            $out[$month] = [
                'month' => $month, 'from' => max($first, $start), 'to' => min($last, $end),
                'reports' => 0, 'master_keys' => [], 'candidates' => 0,
                'preview_items' => 0, 'withheld_items' => 0,
            ];
            $cursor = $cursor->modify('first day of next month');
        }
        return $out;
    }

    /** Excel formula injection guard for untrusted strings in CSV. */
    public static function spreadsheetText(mixed $value): string
    {
        $s = (string) ($value ?? '');
        return preg_match('/^[\x00-\x20]*[=+\-@]/u', $s) ? "'" . $s : $s;
    }
}
