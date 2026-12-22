<?php

namespace App\Services\NewLplpo;

use RuntimeException;

/** Deterministic rules. No float arithmetic, no latest-ID replacement, no stock aggregation. */
final class BekasiEffectiveRules
{
    public const VERSION = '1.0.2.2B.1';

    public const SOURCE_FIELDS = [
        'RUTIN' => ['stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin'],
        'PROGRAM' => ['stok_awal_program', 'penerimaan_program', 'penggunaan_program'],
        'JKN' => ['stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn'],
    ];

    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public static function hash(mixed $value): string
    {
        return hash('sha256', self::json($value));
    }

    /** DECIMAL(20,4) canonical string; NULL is not zero. Do not cast to float. */
    public static function decimal(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new RuntimeException('Nilai kuantitas bukan DECIMAL string/integer.');
        }
        if (!preg_match('/^(-?)(\d{1,16})(?:\.(\d{1,4}))?$/D', (string) $value, $m)) {
            throw new RuntimeException('Nilai kuantitas tidak sesuai DECIMAL(20,4).');
        }
        $integer = ltrim($m[2], '0') ?: '0';
        $fraction = str_pad($m[3] ?? '', 4, '0');
        $negative = $m[1] === '-' && ($integer !== '0' || $fraction !== '0000');
        return ($negative ? '-' : '') . $integer . '.' . $fraction;
    }

    public static function makeKeys(
        string $facilityKey, string $number, string $date, int $drugId,
        ?string $expired, array $quantities
    ): array {
        $values = [];
        foreach (array_merge(['stok_optimum', 'permintaan'], ...array_values(self::SOURCE_FIELDS)) as $name) {
            if (!array_key_exists($name, $quantities)) {
                throw new RuntimeException('Kuantitas tidak lengkap: ' . $name);
            }
            $values[$name] = self::decimal($quantities[$name]);
        }

        // obat_id already identifies KFA/name + satuan in the validated normalized database.
        $base = [$facilityKey, $number, $date, $drugId];
        $baseHash = self::hash($base);
        $canonicalHash = self::hash([...$base, $expired]);
        $transactionHash = self::hash($values);
        $stockVector = array_slice($values, 2, null, true);
        $nonzeroStock = count(array_filter($stockVector, fn ($x) => $x !== null && $x !== '0.0000')) > 0;

        return [
            'base_hash' => $baseHash, 'canonical_item_hash' => $canonicalHash,
            'transaction_hash' => $transactionHash, 'quantities' => $values,
            'stock_hash' => $nonzeroStock ? self::hash($stockVector) : null,
        ];
    }

    /** All matching observations remain lineage members; classification is not an approval. */
    public static function flags(
        string $mapping, int $occurrences, int $distinctRaw, int $sources,
        int $variants, int $expiryGroups, bool $sharedStock, int $compareCount
    ): array {
        $flags = [];
        if ($mapping !== 'MAPPED') {
            $flags[] = $mapping; // UNMAPPED or INVALID_MASTER
        }
        if ($variants > 1) {
            $flags[] = 'MULTIVARIANT';
        }
        if ($sharedStock) {
            $flags[] = 'SHARED_STOCK_VECTOR';
        }
        if ($sources > 1 && $mapping === 'MAPPED') {
            $flags[] = 'ALIAS_DUPLICATE';
        }
        if ($occurrences > $distinctRaw) {
            $flags[] = 'REPEATED_PAYLOAD';
        }
        if ($distinctRaw > $sources) {
            $flags[] = 'SEMANTIC_DUPLICATE';
        }
        if ($expiryGroups > 1) {
            $flags[] = 'DIFFERENT_BATCH';
        }
        if ($occurrences !== $compareCount) {
            $flags[] = 'SNAPSHOT_CHANGE';
        }

        return $flags;
    }

    /** Counts per canonical+transaction candidate across snapshots; no row-order dependence. */
    public static function compareCounts(array $before, array $after): array
    {
        $changed = $added = $removed = $new = $missing = 0;
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            $a = (int) ($before[$key] ?? 0);
            $b = (int) ($after[$key] ?? 0);
            $changed += (int) ($a !== $b);
            $added += max(0, $b - $a);
            $removed += max(0, $a - $b);
            $new += (int) ($a === 0 && $b > 0);
            $missing += (int) ($a > 0 && $b === 0);
        }
        return [
            'canonical_membership' => $changed === 0 ? 'YES' : 'NO',
            'changed_candidate_keys' => $changed,
            'new_candidate_keys' => $new,
            'missing_candidate_keys' => $missing,
            'added_canonical_occurrences' => $added,
            'removed_canonical_occurrences' => $removed,
        ];
    }
}
