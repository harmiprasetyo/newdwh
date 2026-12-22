<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiRequestVariantClassifier as Classifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BekasiRequestVariantClassifierTest extends TestCase
{
    private function item(int $id, mixed $request, array $overrides = []): object
    {
        $fields = array_fill_keys(Classifier::FIXED_FIELDS, '0.0000');
        return (object) array_replace($fields, [
            'id' => $id, 'effective_run_id' => 1,
            'canonical_item_hash' => str_repeat('a', 64),
            'facility_key' => 'MASTER:32750200029',
            'nomor_lplpo' => 'LPLPO-TEST', 'tanggal' => '2026-12-02',
            'obat_id' => 10, 'expired_date' => '2027-08-31',
            'stok_optimum' => '530.0000', 'stok_awal_program' => '1500.0000',
            'penerimaan_program' => '1000.0000', 'penggunaan_program' => '510.0000',
            'permintaan' => $request,
        ], $overrides);
    }

    public function test_zero_positive_pair_regardless_of_order(): void
    {
        $a = $this->item(714, '1000.0000');
        $b = $this->item(715, '0');
        foreach ([[$a, $b], [$b, $a]] as $items) {
            $r = Classifier::classify($items);
            $this->assertSame('REQUEST_ONLY_VARIANT', $r['classification']);
            $this->assertSame('ZERO_VS_POSITIVE_PAIR', $r['pattern']);
            $this->assertSame([], $r['changed_fixed_fields']);
        }
    }

    public function test_stock_difference_prevents_request_only(): void
    {
        $r = Classifier::classify([$this->item(1, '0'), $this->item(2, '10', ['penggunaan_program' => '520'])]);
        $this->assertSame('OTHER_MULTIVARIANT', $r['classification']);
        $this->assertSame(['penggunaan_program'], $r['changed_fixed_fields']);
    }

    public function test_optimum_difference_prevents_request_only(): void
    {
        $r = Classifier::classify([$this->item(1, '0'), $this->item(2, '10', ['stok_optimum' => '531'])]);
        $this->assertSame('OTHER_MULTIVARIANT', $r['classification']);
    }

    public function test_null_and_negative_are_not_zero_positive_pairs(): void
    {
        foreach ([null, '-10', '2'] as $value) {
            $r = Classifier::classify([$this->item(1, $value), $this->item(2, '10')]);
            $this->assertSame('REQUEST_ONLY_VARIANT', $r['classification']);
            $this->assertSame('OTHER_REQUEST_PATTERN', $r['pattern']);
        }
    }

    public function test_same_numeric_value_with_different_formats_is_not_request_variant(): void
    {
        $r = Classifier::classify([$this->item(1, '001.0'), $this->item(2, '1.0000')]);
        $this->assertSame('OTHER_MULTIVARIANT', $r['classification']);
    }

    public function test_different_expiry_is_rejected_even_with_same_hash(): void
    {
        $this->expectException(RuntimeException::class);
        Classifier::classify([$this->item(1, '0'), $this->item(2, '10', ['expired_date' => '2028-01-01'])]);
    }

    public function test_three_candidates_do_not_match_pair(): void
    {
        $r = Classifier::classify([$this->item(1, '0'), $this->item(2, '10'), $this->item(3, '20')]);
        $this->assertSame('OTHER_REQUEST_PATTERN', $r['pattern']);
    }

    public function test_null_stock_is_not_zero_stock(): void
    {
        $r = Classifier::classify([$this->item(1, '0'), $this->item(2, '10', ['stok_awal_jkn' => null])]);
        $this->assertSame('OTHER_MULTIVARIANT', $r['classification']);
    }
}
