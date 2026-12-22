<?php

namespace App\Services\NewLplpo;

use RuntimeException;

/**
 * Read-only evidence classification. An alias pattern is not a business decision.
 * Never converts a NULL to zero or adds quantities across drugs, units, or reports.
 */
final class BekasiAliasDuplicateRules
{
    public const VERSION = '1.0.2.3C.1';

    public const CLASSES = [
        'CROSS_CODE_ONLY',
        'NEEDS_REVIEW',
        'SAME_CODE_MULTI_IDENTITY',
        'EVIDENCE_MISMATCH',
    ];

    public const QUANTITY_FIELDS = [
        'stok_optimum', 'permintaan',
        'stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin',
        'stok_awal_program', 'penerimaan_program', 'penggunaan_program',
        'stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn',
    ];

    // Source code/name are intentionally excluded. PKM, drug labels and any
    // additional fields remain in the comparison; a difference requires review.
    private const SOURCE_FIELDS = ['smiley_kode_sarana', 'smiley_nama_fasyankes'];

    public static function quantities(array $raw): array
    {
        $out = [];
        foreach (self::QUANTITY_FIELDS as $field) {
            if (!array_key_exists($field, $raw)) {
                throw new RuntimeException('Kuantitas tidak lengkap: ' . $field);
            }
            $out[$field] = BekasiEffectiveRules::decimal($raw[$field]);
        }
        return $out;
    }

    /** Retain all non-source fields, with only exact decimal formatting normalized. */
    public static function comparablePayload(array $raw): array
    {
        foreach (self::quantities($raw) as $field => $value) {
            $raw[$field] = $value;
        }
        foreach (self::SOURCE_FIELDS as $field) {
            unset($raw[$field]);
        }
        ksort($raw, SORT_STRING);
        return $raw;
    }

    /** Compare fields with strict type/NULL/missing distinctions. */
    public static function changedFields(array $payloads): array
    {
        $values = array_map([self::class, 'comparablePayload'], $payloads);
        if (!$values) {
            return [];
        }
        $keys = [];
        foreach ($values as $value) {
            $keys = array_unique(array_merge($keys, array_keys($value)));
        }
        $changed = [];
        foreach ($keys as $k) {
            $first = [array_key_exists($k, $values[0]), $values[0][$k] ?? null];
            foreach ($values as $value) {
                if ([array_key_exists($k, $value), $value[$k] ?? null] !== $first) {
                    $changed[] = $k;
                    break;
                }
            }
        }
        sort($changed, SORT_STRING);
        return $changed;
    }

    public static function classify(
        int $codes, array $integrityErrors, array $reviewReasons
    ): string {
        if ($integrityErrors !== []) {
            return 'EVIDENCE_MISMATCH';
        }
        if ($codes < 2) {
            return 'SAME_CODE_MULTI_IDENTITY';
        }
        return $reviewReasons === [] ? 'CROSS_CODE_ONLY' : 'NEEDS_REVIEW';
    }

    /**
     * Multiply DECIMAL(20,4) by a bounded nonnegative observation count.
     * Result may exceed DECIMAL(20,4), so keep it as a string. No float/BCMath.
     */
    public static function multiply(mixed $value, int $factor): ?string
    {
        $value = BekasiEffectiveRules::decimal($value);
        if ($factor < 0 || $factor > 25000) {
            throw new RuntimeException('Faktor simulasi di luar batas.');
        }
        if ($value === null) {
            return null;
        }
        $negative = str_starts_with($value, '-');
        $digits = str_replace(['-', '.'], '', $value);
        $carry = 0;
        $result = '';
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = ((int) $digits[$i]) * $factor + $carry;
            $result = (string) ($n % 10) . $result;
            $carry = intdiv($n, 10);
        }
        if ($carry > 0) {
            $result = (string) $carry . $result;
        }
        $result = ltrim($result, '0');
        $sign = $negative && $result !== '' ? '-' : '';
        $padded = str_pad($result, 5, '0', STR_PAD_LEFT);
        return $sign . substr($padded, 0, -4) . '.' . substr($padded, -4);
    }

    /**
     * Scenario: sum one value for each distinct raw member vs one candidate.
     * Difference is arithmetic only; it does NOT assert that one member is correct.
     */
    public static function simulation(array $quantities, int $distinctRaw, int $observations): array
    {
        if ($distinctRaw < 1 || $observations < $distinctRaw) {
            throw new RuntimeException('Counter simulasi tidak konsisten.');
        }
        $rows = [];
        foreach (self::quantities($quantities) as $field => $value) {
            $rows[$field] = [
                'candidate' => $value,
                'raw_sum' => self::multiply($value, $distinctRaw),
                'raw_difference' => self::multiply($value, $distinctRaw - 1),
                'observation_sum' => self::multiply($value, $observations),
                'observation_difference' => self::multiply($value, $observations - 1),
            ];
        }
        return $rows;
    }
}
