<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiLplpoExcelExport;
use App\Services\NewLplpo\BekasiMonthlyQuantityService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

final class BekasiLplpoExcelExportTest extends TestCase
{
    public function test_source_codes_match_monthly_filter(): void
    {
        self::assertSame(['RUTIN','PROGRAM','JKN'], BekasiLplpoExcelExport::sourceCodes('ALL'));
        self::assertSame(['JKN'], BekasiLplpoExcelExport::sourceCodes('JKN'));
    }

    public function test_workbook_preserves_scope_format_precision_and_masking(): void
    {
        if (!class_exists(Spreadsheet::class)) {
            self::markTestSkipped('PhpSpreadsheet belum terpasang.');
        }

        $data = [
            'source' => 'PROGRAM',
            'run' => (object) ['id' => 1],
            'month' => '2026-12',
            'period' => ['from'=>'2026-12-01','to'=>'2026-12-18','partial'=>true],
            'access' => ['label' => 'JAKA MULYA'],
            'filters' => [],
        ];
        $r = [
            'master'=>'32750200019','nama_pkm'=>'JAKA MULYA','kode_kfa'=>'000920',
            'nama_obat'=>'=1+1','satuan'=>'Tablet','preview'=>true,'status'=>'PREVIEW',
            'stok_optimum'=>'1234567890123456.0000','permintaan'=>'0.0000',
            'expired_date'=>'2029-01-01','nomor_lplpo'=>'LPLPO-test','tanggal'=>'2026-12-01','reason'=>null,
            'values'=>[],
        ];
        foreach (BekasiMonthlyQuantityService::SOURCES as $source) {
            $r['values'][$source] = [
                'opening'=>'20.0000','received'=>null,'available'=>null,'used'=>'2.0000','closing'=>null,
            ];
        }
        // Even an inconsistent row handed to the exporter must not leak withheld values.
        $review = array_replace($r, ['preview'=>false,'status'=>'REVIEW','reason'=>'Perlu verifikasi']);
        $book = (new BekasiLplpoExcelExport())->build(collect([$r,$review]), $data);
        $file = tempnam(sys_get_temp_dir(), 'bekasi-xlsx-');
        try {
            (new Xlsx($book))->save($file);
            $loaded = IOFactory::createReader('Xlsx')->load($file);
            try {
                $sheet = $loaded->getActiveSheet();
                self::assertStringContainsString('NOT APPROVED', $sheet->getCell('A2')->getValue());
                self::assertSame('G8', $sheet->getFreezePane());
                self::assertSame('Program', $sheet->getCell('G7')->getValue());
                self::assertSame('000920', $sheet->getCell('D8')->getValue());
                self::assertSame('=1+1', $sheet->getCell('E8')->getValue());
                self::assertSame(DataType::TYPE_STRING, $sheet->getCell('E8')->getDataType());
                self::assertSame('NULL', $sheet->getCell('H8')->getValue());
                self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('G8')->getDataType());
                self::assertSame('1234567890123456.0000', $sheet->getCell('L8')->getValue());
                self::assertSame(DataType::TYPE_STRING, $sheet->getCell('L8')->getDataType());
                self::assertSame(0.0, (float) $sheet->getCell('M8')->getValue());
                self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('M8')->getDataType());
                self::assertTrue(in_array($sheet->getCell('G9')->getValue(), [null,''], true));
                self::assertTrue(in_array($sheet->getCell('M9')->getValue(), [null,''], true));
                self::assertTrue(in_array($sheet->getCell('N9')->getValue(), [null,''], true));
                self::assertSame('REVIEW', $sheet->getCell('Q9')->getValue());
            } finally {
                $loaded->disconnectWorksheets();
            }
        } finally {
            $book->disconnectWorksheets();
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
