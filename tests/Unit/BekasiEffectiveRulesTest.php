<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiEffectiveRules as Rules;
use PHPUnit\Framework\TestCase;

final class BekasiEffectiveRulesTest extends TestCase
{
    private function quantities(): array
    {
        return array_fill_keys(array_merge(
            ['stok_optimum', 'permintaan'], ...array_values(Rules::SOURCE_FIELDS)
        ), '0.00');
    }

    public function test_decimal_preserves_null_and_precision(): void
    {
        $this->assertNull(Rules::decimal(null));
        $this->assertSame('0.0000', Rules::decimal('-0.00'));
        $this->assertSame('9999999999999999.9999', Rules::decimal('9999999999999999.9999'));
        $this->assertSame('1.2500', Rules::decimal('01.25'));
    }

    public function test_alias_canonicalizes_but_variant_and_expiry_stay_distinct(): void
    {
        $q = $this->quantities();
        $q['penerimaan_program'] = '100.00';
        $keys = fn ($f, $e, $v) => Rules::makeKeys($f, 'LPLPO-1', '2026-12-01', 8, $e, $v);
        $a = $keys('MASTER:32750200027', '2028-12-31', $q);
        $b = $keys('MASTER:32750200027', '2028-12-31', $q);
        $this->assertSame($a, $b);

        $q['permintaan'] = '100';
        $c = $keys('MASTER:32750200027', '2028-12-31', $q);
        $this->assertSame($a['canonical_item_hash'], $c['canonical_item_hash']);
        $this->assertNotSame($a['transaction_hash'], $c['transaction_hash']);
        $this->assertSame($a['stock_hash'], $c['stock_hash']);

        $d = $keys('MASTER:32750200027', null, $q);
        $this->assertNotSame($c['canonical_item_hash'], $d['canonical_item_hash']);
        $this->assertSame($c['base_hash'], $d['base_hash']);

        $e = $keys('SOURCE:another', null, $q);
        $this->assertNotSame($d['canonical_item_hash'], $e['canonical_item_hash']);
    }

    public function test_null_is_not_zero(): void
    {
        $q = $this->quantities();
        $a = Rules::makeKeys('SOURCE:1', 'X', '2026-12-01', 1, null, $q);
        $q['stok_optimum'] = null;
        $b = Rules::makeKeys('SOURCE:1', 'X', '2026-12-01', 1, null, $q);
        $this->assertNotSame($a['transaction_hash'], $b['transaction_hash']);
        $this->assertNull($a['stock_hash']);
    }

    public function test_flags_keep_alias_and_repeats_separate(): void
    {
        $this->assertSame(['ALIAS_DUPLICATE', 'REPEATED_PAYLOAD'], Rules::flags('MAPPED', 3, 2, 2, 1, 1, false, 3));
        $this->assertSame(['UNMAPPED', 'MULTIVARIANT', 'SHARED_STOCK_VECTOR', 'DIFFERENT_BATCH', 'SNAPSHOT_CHANGE'],
            Rules::flags('UNMAPPED', 1, 1, 1, 2, 2, true, 0));
        $this->assertSame([], Rules::flags('MAPPED', 1, 1, 1, 1, 1, false, 1));
    }

    public function test_canonical_comparison_counts_multiplicity(): void
    {
        $same = Rules::compareCounts(['a' => 2, 'b' => 2], ['b' => 2, 'a' => 2]);
        $this->assertSame('YES', $same['canonical_membership']);
        $diff = Rules::compareCounts(['a' => 2, 'b' => 1], ['a' => 1, 'c' => 2]);
        $this->assertSame('NO', $diff['canonical_membership']);
        $this->assertSame(3, $diff['changed_candidate_keys']);
        $this->assertSame(2, $diff['added_canonical_occurrences']);
        $this->assertSame(2, $diff['removed_canonical_occurrences']);
    }
}
