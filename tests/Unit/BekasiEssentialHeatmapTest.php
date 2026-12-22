<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiEssentialHeatmapRules as Rules;
use App\Services\NewLplpo\BekasiEssentialHeatmapService as Heatmap;
use App\Services\NewLplpo\BekasiReportingAccess;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class BekasiEssentialHeatmapTest extends TestCase
{
    private function setting(string $min = '100', string $opt = '200'): array
    {
        return ['minimum' => $min, 'optimum' => $opt];
    }

    private function monthly(?string $closing, bool $preview = true, string $unit = 'Tablet'): array
    {
        return ['preview' => $preview, 'satuan' => $unit, 'values' => ['ALL' => ['closing' => $closing]]];
    }

    public function test_exact_historical_thresholds(): void
    {
        foreach ([
            ['124.9999', '100', Rules::RED],
            ['125', '100', Rules::ORANGE],
            ['134.9999', '100', Rules::ORANGE],
            ['135', '100', Rules::YELLOW],
            ['150', '100', Rules::YELLOW],
            ['150.0001', '100', Rules::GREEN],
            ['0', '100', Rules::RED],
            ['-2', '100', Rules::RED],
            ['1.2500', '1.0000', Rules::ORANGE],
            ['12499999999999998.7500', '9999999999999999.0000', Rules::ORANGE],
            ['12499999999999998.7499', '9999999999999999.0000', Rules::RED],
        ] as [$closing, $min, $expected]) {
            self::assertSame($expected, Rules::colour($closing, $min));
        }
    }

    public function test_percentage_display_exact_without_float(): void
    {
        foreach ([
            ['1800', '1000', '80.00'],
            ['0', '1000', '-100.00'],
            ['-10', '100', '-110.00'],
            ['124.9999', '100', '24.99'],
            ['150.0001', '100', '50.00'],
            ['1', '3', '-66.66'],
            ['4', '3', '33.33'],
            ['100', '100', '0.00'],
            ['9999999999999999.9999', '0.0001', '9999999999999999999800.00'],
        ] as [$closing, $min, $expected]) {
            self::assertSame($expected, Rules::percentage($closing, $min));
        }
        self::assertNull(Rules::percentage('100','0'));
    }

    public function test_zero_not_missing_and_masking_preserved(): void
    {
        $cell = Rules::cell($this->setting(), $this->monthly('0'), 'Tablet');
        self::assertSame(Rules::RED, $cell['status']);
        self::assertSame('0.0000', $cell['closing']);
        self::assertSame('-100.00', $cell['percentage']);

        foreach ([
            [null, $this->monthly('100'), Rules::NOT_ESSENTIAL],
            [$this->setting(), null, Rules::NO_DATA],
            [$this->setting(), $this->monthly(null), Rules::NO_DATA],
            [$this->setting(), $this->monthly('100', false), Rules::REVIEW],
            [$this->setting(), $this->monthly('100', true, 'Botol'), Rules::REVIEW],
        ] as [$setting, $row, $expected]) {
            $cell = Rules::cell($setting, $row, 'Tablet');
            self::assertSame($expected, $cell['status']);
            self::assertNull($cell['closing']);
            self::assertNull($cell['percentage']);
        }

        $zeroMin = Rules::cell($this->setting('0'), $this->monthly('200'), 'Tablet');
        self::assertSame(Rules::NO_THRESHOLD, $zeroMin['status']);
        self::assertSame('200.0000', $zeroMin['closing']);
        self::assertNull($zeroMin['percentage']);
    }

    public function test_cross_year_settings_and_same_drug_unit_identity(): void
    {
        $drug = ['obat_id' => 1, 'unit' => 'Tablet', 'settings' => [2026 => $this->setting('100'), 2027 => $this->setting('200')]];
        $columns = [
            ['master' => '32750200001', 'month' => '2026-12'],
            ['master' => '32750200001', 'month' => '2027-01'],
            ['master' => '32750200001', 'month' => '2028-01'],
        ];

        $rows = [];
        foreach ($columns as $col) {
            $rows[] = $this->monthly('150') + $col + ['obat_id' => 1];
        }
        // A different drug ID must never be substituted because its name/units look similar.
        $rows[] = $this->monthly('9999') + $columns[0] + ['obat_id' => 2];

        $cells = Heatmap::cells($drug, $columns, Heatmap::keyMonthlyRows($rows));
        self::assertSame([Rules::YELLOW, Rules::RED, Rules::NOT_ESSENTIAL], array_column($cells, 'status'));
        self::assertSame(['50.00','-25.00',null], array_column($cells, 'percentage'));

        $rows[] = $this->monthly('200') + $columns[0] + ['obat_id' => 1];
        $dupe = Heatmap::cells($drug, $columns, Heatmap::keyMonthlyRows($rows));
        self::assertSame(Rules::REVIEW, $dupe[0]['status']);
        self::assertNull($dupe[0]['closing']);
    }

    public function test_master_scope_and_role_specific_columns(): void
    {
        $masterA = '32750200001';
        $masterB = '32750200002';
        $masters = collect([
            (object) ['kodeFaskes' => $masterA, 'namaFaskes' => 'Pondok Gede'],
            (object) ['kodeFaskes' => $masterB, 'namaFaskes' => 'Jatibening'],
        ])->keyBy('kodeFaskes');

        $service = app(Heatmap::class);
        $run = (object) ['scope' => '2026-11-13:2027-01-18'];
        $admin = BekasiReportingAccess::resolve(1, '', '', '', null, $masters);
        $city = $service->periods($run, false, ['month' => '2026-12']);
        $columns = $service->columns($admin, $city);
        self::assertSame([$masterA, $masterB], array_column($columns, 'master'));
        self::assertSame(['2026-12','2026-12'], array_column($columns, 'month'));

        $faskes = BekasiReportingAccess::resolve(5, '32', '3275', $masterB, null, $masters);
        $timeline = $service->periods($run, true, ['from_month' => '2026-11', 'to_month' => '2027-01']);
        $columns = $service->columns($faskes, $timeline);
        self::assertSame([$masterB,$masterB,$masterB], array_column($columns, 'master'));
        self::assertSame(['2026-11','2026-12','2027-01'], array_column($columns, 'month'));
        self::assertSame([true,false,true], array_column($columns, 'partial'));

        try {
            BekasiReportingAccess::resolve(3, '32', '3275', $masterB, $masterA, $masters);
            self::fail('Permintaan Puskesmas lain harus ditolak.');
        } catch (HttpExceptionInterface $e) {
            self::assertSame(403, $e->getStatusCode());
        }
    }

    public function test_out_of_scope_month_rejected(): void
    {
        $service = app(Heatmap::class);
        $this->expectException(ValidationException::class);
        $service->periods((object) ['scope' => '2026-11-13:2026-12-18'], true,
            ['from_month' => '2026-10', 'to_month' => '2026-12']);
    }
}
