<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiQualityReviewService as Review;
use PHPUnit\Framework\TestCase;

final class BekasiQualityReviewComparisonTest extends TestCase
{
    private function row(array $overrides = []): object
    {
        $values = array_fill_keys(array_keys(Review::FIELDS), '0.0000');
        $values['expired_date'] = '2028-12-31';
        $values['stok_awal_program'] = '100.0000';

        return (object) array_replace($values, $overrides);
    }

    public function test_identical_decimals_have_no_highlight(): void
    {
        $this->assertSame([], Review::changedFields([
            $this->row(), $this->row(['stok_awal_program' => '100.00']),
        ]));
    }

    public function test_permintaan_and_null_expiry_remain_separate(): void
    {
        $this->assertSame(['expired_date', 'permintaan'], Review::changedFields([
            $this->row(), $this->row(['expired_date' => null, 'permintaan' => '1500.00']),
        ]));
    }

    public function test_null_is_not_zero_and_stock_change_is_visible(): void
    {
        $this->assertSame(['stok_optimum', 'penerimaan_program'], Review::changedFields([
            $this->row(), $this->row(['stok_optimum' => null, 'penerimaan_program' => '9']),
        ]));
    }

    public function test_empty_group_has_no_differences(): void
    {
        $this->assertSame([], Review::changedFields([]));
    }
}
