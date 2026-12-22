<?php

namespace App\Services\NewLplpo;

use RuntimeException;

/**
 * Classifies observations in the effective candidate layer only.
 * No quantity is summed, selected, or approved by this class.
 */
final class BekasiRequestVariantClassifier
{
    public const VERSION = '1.0.2.3B.1';

    public const FIXED_FIELDS = [
        'stok_optimum',
        'stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin',
        'stok_awal_program', 'penerimaan_program', 'penggunaan_program',
        'stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn',
    ];

    public static function classify(array $items): array
    {
        if (count($items) < 2) {
            throw new RuntimeException('Kelompok variasi harus berisi minimal dua kandidat.');
        }

        $first = $items[0];
        // Canonical key includes expiry, but also verify explicit source identity fields.
        $identity = self::identity($first);
        $fixed = [];
        $requests = [];

        foreach ($items as $item) {
            if (self::identity($item) !== $identity) {
                throw new RuntimeException('Identitas kanonis tidak konsisten pada kelompok ' . $first->canonical_item_hash);
            }

            foreach (self::FIXED_FIELDS as $field) {
                $value = BekasiEffectiveRules::decimal($item->{$field});
                $fixed[$field][json_encode($value, JSON_THROW_ON_ERROR)] = true;
            }

            $value = BekasiEffectiveRules::decimal($item->permintaan);
            $requests[] = ['id' => (int) $item->id, 'value' => $value];
        }

        $changed = array_keys(array_filter($fixed, fn ($values) => count($values) > 1));
        $distinct = array_unique(array_map(
            fn ($r) => json_encode($r['value'], JSON_THROW_ON_ERROR),
            $requests
        ));
        $requestOnly = $changed === [] && count($distinct) > 1;

        $zero = $positive = $negative = $null = 0;
        foreach ($requests as $request) {
            $v = $request['value'];
            if ($v === null) {
                $null++;
            } elseif ($v === '0.0000') {
                $zero++;
            } elseif (str_starts_with($v, '-')) {
                $negative++;
            } else {
                $positive++;
            }
        }

        $pair = $requestOnly && count($items) === 2 && $zero === 1 && $positive === 1;

        return [
            'classification' => $requestOnly ? 'REQUEST_ONLY_VARIANT' : 'OTHER_MULTIVARIANT',
            'pattern' => $requestOnly
                ? ($pair ? 'ZERO_VS_POSITIVE_PAIR' : 'OTHER_REQUEST_PATTERN')
                : 'OTHER_MULTIVARIANT',
            'changed_fixed_fields' => $changed,
            'request_differs' => count($distinct) > 1,
            'candidate_count' => count($items),
            'requests' => $requests,
            'zero_count' => $zero,
            'positive_count' => $positive,
            'negative_count' => $negative,
            'null_count' => $null,
        ];
    }

    private static function identity(object $item): array
    {
        return [
            (int) $item->effective_run_id,
            (string) $item->canonical_item_hash,
            (string) $item->facility_key,
            (string) $item->nomor_lplpo,
            (string) $item->tanggal,
            (int) $item->obat_id,
            $item->expired_date === null ? null : (string) $item->expired_date,
        ];
    }
}
