<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Read-only XLSX projection of the same scoped, masked monthly rows as the UI.
 * No query, aggregation, candidate selection, formula or approval occurs here.
 */
final class BekasiLplpoExcelExport
{
    public const MAX_ROWS = 5000;

    private const GROUPS = [
        'opening' => ['Stok Awal', 'E8F1F8'],
        'received' => ['Penerimaan', 'E1F3ED'],
        'available' => ['Persediaan', 'EAF2F5'],
        'used' => ['Pemakaian', 'E9EDF8'],
        'closing' => ['Sisa Stok Terhitung', 'FFF0D6'],
    ];

    private const SOURCES = [
        'RUTIN' => 'Rutin',
        'PROGRAM' => 'Program',
        'JKN' => 'JKN',
    ];

    public static function sourceCodes(string $selection): array
    {
        if ($selection === 'ALL') {
            return array_keys(self::SOURCES);
        }
        if (!isset(self::SOURCES[$selection])) {
            throw new RuntimeException('Sumber persediaan tidak valid.');
        }
        return [$selection];
    }

    private static function cell(int $column, int $row): string
    {
        return Coordinate::stringFromColumnIndex($column) . $row;
    }

    private function text(Worksheet $sheet, int $column, int $row, ?string $value): void
    {
        // Explicit text: protect leading zeros in codes and avoid formula injection.
        $sheet->setCellValueExplicit(self::cell($column, $row), $value ?? '', DataType::TYPE_STRING);
    }

    private function quantity(Worksheet $sheet, int $column, int $row, mixed $value, bool $preview): void
    {
        if (!$preview) {
            $this->text($sheet, $column, $row, null);
            return;
        }
        if ($value === null) {
            $this->text($sheet, $column, $row, 'NULL');
            return;
        }

        $decimal = (string) $value;
        if (!preg_match('/^-?\d+(?:\.\d{1,4})?$/D', $decimal)) {
            throw new RuntimeException('Format kuantitas XLSX tidak valid.');
        }

        // Never coerce high precision quantities into Excel's 15-digit numeric limit.
        // Conservative: count all digits after leading zeroes, including scale.
        $digits = ltrim(str_replace(['-', '.'], '', $decimal), '0');
        if (strlen($digits) > 15) {
            $this->text($sheet, $column, $row, $decimal);
            return;
        }

        $address = self::cell($column, $row);
        $sheet->setCellValueExplicit($address, $decimal, DataType::TYPE_NUMERIC);
        $sheet->getStyle($address)->getNumberFormat()->setFormatCode('#,##0.0000');
    }

    public function build(Collection $rows, array $data): Spreadsheet
    {
        if ($rows->count() > self::MAX_ROWS) {
            throw new RuntimeException('Terlalu banyak baris untuk XLSX; gunakan filter atau CSV.');
        }

        $sources = self::sourceCodes($data['source']);
        $book = new Spreadsheet();

        try {
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('Rekap LPLPO Preview');
            $lastColumn = 6 + count(self::GROUPS) * count($sources) + 7;
            $last = Coordinate::stringFromColumnIndex($lastColumn);

            $meta = [
                'LAPORAN PEMAKAIAN DAN LEMBAR PERMINTAAN OBAT - KOTA BEKASI',
                'PREVIEW - NOT APPROVED | Effective run #' . $data['run']->id,
                'Bulan tanggal LPLPO: ' . $data['month'] . ' | Cakupan: ' . $data['period']['from']
                    . ' s/d ' . $data['period']['to'] . ($data['period']['partial'] ? ' (parsial)' : '')
                    . ' | ' . $data['access']['label'],
                'Sumber: ' . $data['source'] . ' | Satuan: ' . ($data['filters']['unit'] ?? 'Semua')
                    . ' | Kualitas: ' . ($data['filters']['status'] ?? 'Semua')
                    . ' | Cari: ' . ($data['filters']['q'] ?? '-')
                    . ' | Baris: ' . $rows->count() . ' | Preview: ' . $rows->where('preview', true)->count(),
                'Sisa = awal + penerimaan - pemakaian. Permintaan/optimum: seluruh sumber. NULL tidak diketahui; REVIEW dikosongkan. Desimal >15 digit disimpan sebagai teks. Bukan laporan final.',
            ];
            foreach ($meta as $i => $line) {
                $row = $i + 1;
                $sheet->mergeCells("A{$row}:{$last}{$row}");
                $this->text($sheet, 1, $row, $line);
            }
            $sheet->getStyle('A1:' . $last . '1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A2:' . $last . '2')->getFont()->setBold(true)->getColor()->setRGB('945100');
            $sheet->getStyle('A3:' . $last . '5')->getAlignment()->setWrapText(true);
            foreach ([1=>24, 2=>21, 3=>30, 4=>32, 5=>32] as $row => $height) {
                $sheet->getRowDimension($row)->setRowHeight($height);
            }

            $column = 1;
            foreach (['No', 'Kode Master Faskes', 'Puskesmas', 'Kode KFA', 'Nama Obat / BMHP', 'Satuan'] as $title) {
                $this->verticalHeader($sheet, $column++, $title);
            }

            foreach (self::GROUPS as $field => [$title, $color]) {
                $start = $column;
                $end = $column + count($sources) - 1;
                if ($start !== $end) {
                    $sheet->mergeCells(self::cell($start, 6) . ':' . self::cell($end, 6));
                }
                $this->text($sheet, $start, 6, $title);
                foreach ($sources as $source) {
                    $this->text($sheet, $column++, 7, self::SOURCES[$source]);
                }
                $sheet->getStyle(self::cell($start, 6) . ':' . self::cell($end, 7))
                    ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            }

            foreach (['Stok Optimum', 'Permintaan', 'ED', 'Nomor LPLPO', 'Tanggal LPLPO', 'Status', 'Keterangan'] as $title) {
                $this->verticalHeader($sheet, $column++, $title);
            }

            $header = $sheet->getStyle('A6:' . $last . '7');
            $header->getFont()->setBold(true);
            $header->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getRowDimension(6)->setRowHeight(35);
            $sheet->getRowDimension(7)->setRowHeight(21);

            $rowNumber = 8;
            foreach ($rows as $r) {
                $column = 1;
                $sheet->setCellValueExplicit(self::cell($column++, $rowNumber), $rowNumber - 7, DataType::TYPE_NUMERIC);
                foreach (['master', 'nama_pkm', 'kode_kfa', 'nama_obat', 'satuan'] as $field) {
                    $this->text($sheet, $column++, $rowNumber, isset($r[$field]) ? (string) $r[$field] : null);
                }
                foreach (self::GROUPS as $field => $_) {
                    foreach ($sources as $source) {
                        $this->quantity($sheet, $column++, $rowNumber, $r['values'][$source][$field], $r['preview']);
                    }
                }
                foreach (['stok_optimum', 'permintaan'] as $field) {
                    $this->quantity($sheet, $column++, $rowNumber, $r[$field], $r['preview']);
                }
                foreach (['expired_date', 'nomor_lplpo', 'tanggal', 'status', 'reason'] as $field) {
                    $value = !$r['preview'] && in_array($field, ['expired_date','nomor_lplpo','tanggal'], true)
                        ? null : ($r[$field] ?? null);
                    $this->text($sheet, $column++, $rowNumber, $value);
                }
                if (!$r['preview']) {
                    $sheet->getStyle("A{$rowNumber}:{$last}{$rowNumber}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF9ED');
                }
                $rowNumber++;
            }

            $finalRow = max(7, $rowNumber - 1);
            $sheet->getStyle("A6:{$last}{$finalRow}")->getBorders()
                ->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('DFE7ED');
            $sheet->getDefaultColumnDimension()->setWidth(13);
            foreach ([1=>6,2=>19,3=>25,4=>13,5=>46,6=>16,
                $lastColumn-3=>25,$lastColumn-1=>16,$lastColumn=>45] as $col => $width) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setWidth($width);
            }
            $sheet->freezePane('G8');
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                ->setPaperSize(PageSetup::PAPERSIZE_A3)->setFitToWidth(1)->setFitToHeight(0)
                ->setPrintArea("A1:{$last}{$finalRow}")->setRowsToRepeatAtTopByStartAndEnd(6, 7);

            return $book;
        } catch (\Throwable $e) {
            $book->disconnectWorksheets();
            throw $e;
        }
    }

    private function verticalHeader(Worksheet $sheet, int $column, string $text): void
    {
        $range = self::cell($column, 6) . ':' . self::cell($column, 7);
        $sheet->mergeCells($range);
        $this->text($sheet, $column, 6, $text);
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDF3F8');
    }
}
