<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiReportingPreviewRules as Rules;
use PHPUnit\Framework\TestCase;

final class BekasiReportingPreviewRulesTest extends TestCase
{
    private function item(): object
    {
        $row = (object) [
            'facility_key' => 'MASTER:32750200019', 'nomor_lplpo' => 'LPLPO-TEST',
            'tanggal' => '2026-12-01', 'obat_id' => 42, 'expired_date' => '2028-06-30',
        ];
        foreach (Rules::QUANTITIES as $field => $label) {
            $row->{$field} = '10.0000';
        }
        $row->stok_optimum = null;
        $row->permintaan = '0.0000';
        return $row;
    }

    public function test_preview_only_clean_single_candidate_on_stable_snapshot(): void
    {
        self::assertSame([], Rules::blockers([], 1, true, false));
        self::assertContains('ALIAS_DUPLICATE', Rules::blockers(['ALIAS_DUPLICATE'], 1, true, false));
        self::assertContains('CURRENT_MAPPING_NOT_VALID', Rules::blockers(['CURRENT_MAPPING_NOT_VALID'], 1, true, false));
        self::assertContains('SNAPSHOT_NOT_STABLE', Rules::blockers([], 1, false, false));
        self::assertContains('MULTIPLE_CANDIDATES_OR_EXPIRIES', Rules::blockers([], 2, true, false));
        self::assertContains('BASE_REQUIRES_REVIEW', Rules::blockers([], 2, true, true));
    }

    public function test_withheld_never_exposes_quantity_and_null_is_distinct_from_zero(): void
    {
        $row = $this->item();
        $shown = Rules::quantities($row, true);
        self::assertNull($shown['stok_optimum']);
        self::assertSame('0.0000', $shown['permintaan']);
        self::assertSame('10.0000', $shown['stok_awal_program']);
        $hidden = Rules::quantities($row, false);
        self::assertCount(count(Rules::QUANTITIES), $hidden);
        foreach ($hidden as $v) {
            self::assertNull($v);
        }
    }

    public function test_report_identity_and_base_group_do_not_mix_drugs_or_reports(): void
    {
        $a = $this->item();
        $b = clone $a;
        $b->expired_date = '2029-01-01';
        self::assertSame(Rules::reportKey($a), Rules::reportKey($b));
        self::assertSame(Rules::baseKey($a), Rules::baseKey($b));
        $b->obat_id = 43;
        self::assertSame(Rules::reportKey($a), Rules::reportKey($b));
        self::assertNotSame(Rules::baseKey($a), Rules::baseKey($b));
        $b->tanggal = '2026-12-02';
        self::assertNotSame(Rules::reportKey($a), Rules::reportKey($b));
        $b = clone $a;
        $b->facility_key = 'MASTER:32750200028';
        self::assertNotSame(Rules::reportKey($a), Rules::reportKey($b));
    }

    public function test_month_ranges_are_clipped_to_snapshot(): void
    {
        $periods = Rules::monthRanges('2026-11-13', '2026-12-18');
        self::assertSame(['2026-11', '2026-12'], array_keys($periods));
        self::assertSame('2026-11-13', $periods['2026-11']['from']);
        self::assertSame('2026-11-30', $periods['2026-11']['to']);
        self::assertSame('2026-12-01', $periods['2026-12']['from']);
        self::assertSame('2026-12-18', $periods['2026-12']['to']);
        self::assertSame('2028-02-29', Rules::monthRanges('2028-02-01', '2028-03-01')['2028-02']['to']);
    }

    public function test_csv_formula_injection_is_escaped(): void
    {
        self::assertSame("'=1+1", Rules::spreadsheetText('=1+1'));
        self::assertSame("'  @abc", Rules::spreadsheetText('  @abc'));
        self::assertSame('32750200019', Rules::spreadsheetText('32750200019'));
    }
}
