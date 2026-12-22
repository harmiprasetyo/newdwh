<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiMonthlyQuantityService as Monthly;
use App\Services\NewLplpo\BekasiReportingAccess;
use App\Services\NewLplpo\BekasiAutomaticDatasetSelector as Dataset;
use App\Services\NewLplpo\BekasiLplpoExcelExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Services\NewLplpo\BekasiReportingPreviewRules;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BekasiPharmacyController extends Controller
{
    public function __construct(
        private Monthly $service,
        private BekasiReportingAccess $access,
        private Dataset $datasets
    ) {
    }

    private function context(Request $request): array
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'province' => ['nullable', Rule::in(['32'])],
            'city' => ['nullable', Rule::in(['3275'])],
            'faskes' => ['nullable', 'string', 'max:40'],
            'unit' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', Rule::in(['ALL', 'RUTIN', 'PROGRAM', 'JKN'])],
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['PREVIEW', 'REVIEW'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        // Authorize before exposing any runs, totals, data or dropdowns.
        $access = $this->access->scope($request->user(), $filters['faskes'] ?? null);
        // Ignore old ?run= links: operational users cannot override the automatic choice.
        $catalog = $this->datasets->catalog();
        $months = Dataset::monthOptions($catalog);
        $month = $filters['month'] ?? array_key_last($catalog);
        $entry = $month !== null ? ($catalog[$month] ?? null) : null;
        $run = $entry['run'] ?? null;
        if (!$run) {
            return compact('run', 'months', 'month', 'access', 'filters');
        }
        $period = $entry['period'];
        // Existing scan performs full structural and quantity checks. A failed
        // check is not a reason to silently display another snapshot.
        $rows = $this->service->dataset($run, $period, $access);
        $units = collect($rows)->pluck('satuan')->unique()->sort()->values();
        $unit = $filters['unit'] ?? ($units->containsStrict('Tablet') ? 'Tablet' : $units->first());
        if ($unit !== null && !$units->containsStrict($unit)) {
            throw ValidationException::withMessages(['unit' => 'Satuan tidak tersedia dalam filter dan hak akses terpilih.']);
        }

        $source = $filters['source'] ?? 'ALL';
        $params = [
            'month' => $month, 'faskes' => $access['selected'],
            'province' => '32', 'city' => '3275', 'unit' => $unit, 'source' => $source,
        ];

        $scopeParams = array_intersect_key($params, array_flip(['month','faskes','province','city']));
        return compact('run', 'months', 'month', 'period', 'access', 'rows', 'units', 'unit',
            'source', 'filters', 'params', 'scopeParams');
    }

    public function index(Request $request)
    {
        $data = $this->context($request);
        if ($data['run']) {
            $data['analysis'] = $this->service->analytics($data['rows'], $data['unit'] ?? '', $data['source']);
            unset($data['rows']);
        }

        return response()->view('newlplpo.bekasi.pharmacy.index', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    private function selected(array $data)
    {
        $q = trim($data['filters']['q'] ?? '');
        $status = $data['filters']['status'] ?? '';
        return collect($data['rows'])->filter(function ($r) use ($data, $q, $status) {
            return (($data['filters']['unit'] ?? '') === '' || $r['satuan'] === $data['unit'])
                && ($status === '' || $r['status'] === $status)
                && ($q === '' || mb_stripos(implode(' ', [
                    $r['nama_pkm'], $r['nama_obat'], $r['kode_kfa'] ?? '', $r['satuan']
                ]), $q) !== false);
        })->values();
    }

    public function monthly(Request $request)
    {
        $data = $this->context($request);
        if ($data['run']) {
            $selected = $this->selected($data);
            $query = $data['params'];
            if (empty($data['filters']['unit'])) {
                unset($query['unit']); // monthly defaults to all units, not chart's default.
            }
            $query += ['q' => $data['filters']['q'] ?? '', 'status' => $data['filters']['status'] ?? ''];
            $perPage = 50;
            $page = min((int) ($data['filters']['page'] ?? 1), max(1, (int) ceil($selected->count() / $perPage)));
            $data['rows'] = new LengthAwarePaginator(
                $selected->forPage($page, $perPage)->values(), $selected->count(), $perPage, $page,
                ['path' => route('newlplpo.bekasi.dashboard.monthly'), 'query' => $query]
            );
            $data['monthlyParams'] = $query;
            $data['previewCount'] = $selected->where('preview', true)->count();
        }
        return response()->view('newlplpo.bekasi.pharmacy.monthly', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request)
    {
        $data = $this->context($request);
        abort_unless($data['run'], 404);
        abort_unless($data['access']['selected'] !== '', 422, 'Pilih satu Puskesmas untuk mencetak format LPLPO.');
        $selected = $this->selected($data);
        $data['rows'] = $selected;
        $data['previewCount'] = $selected->where('preview', true)->count();
        return response()->view('newlplpo.bekasi.pharmacy.print', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    /** Legacy rekap.data now routes here. It no longer returns unscoped raw/API data. */
    public function monthlyData(Request $request)
    {
        $data = $this->context($request);
        if (!$data['run']) {
            return response()->json(['status' => 'NOT_APPROVED', 'data' => []])
                ->header('Cache-Control', 'private, no-store');
        }
        $selected = $this->selected($data);
        $page = (int) ($data['filters']['page'] ?? 1);
        return response()->json([
            'status' => 'NOT_APPROVED', 'period' => $data['period'],
            'total' => $selected->count(), 'page' => $page, 'per_page' => 50,
            'data' => $selected->forPage($page, 50)->values()->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function excel(Request $request, BekasiLplpoExcelExport $export)
    {
        $data = $this->context($request);
        abort_unless($data['run'], 404);
        abort_unless(class_exists(Spreadsheet::class) && class_exists(Xlsx::class), 503,
            'Ekspor Excel memerlukan PhpSpreadsheet. Gunakan CSV atau hubungi administrator.');

        $rows = $this->selected($data);
        abort_if($rows->count() > BekasiLplpoExcelExport::MAX_ROWS, 422,
            'Maksimal 5.000 baris untuk XLSX. Persempit filter atau gunakan CSV.');

        $book = $export->build($rows, $data);
        $name = 'LPLPO_Bekasi_PREVIEW_' . $data['month'] . '_run-' . $data['run']->id . '.xlsx';

        return response()->streamDownload(static function () use ($book) {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function export(Request $request)
    {
        $data = $this->context($request);
        abort_unless($data['run'], 404);
        $rows = $this->selected($data);
        $name = 'LPLPO_Bekasi_PREVIEW_' . $data['month'] . '_run-' . $data['run']->id . '.csv';
        $sources = BekasiLplpoExcelExport::sourceCodes($data['source']);
        return response()->streamDownload(function () use ($rows, $data, $sources) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $header = ['status_pelaporan', 'status_baris', 'effective_run', 'bulan_tanggal_lplpo',
                'cakupan_mulai', 'cakupan_sampai', 'kode_faskes', 'puskesmas', 'kode_kfa', 'nama_obat',
                'satuan', 'nomor_lplpo', 'tanggal_lplpo', 'ed'];
            foreach (Monthly::MEASURES as $field) {
                foreach ($sources as $source) {
                    $header[] = $field . '_' . strtolower($source);
                }
            }
            $header = array_merge($header, ['stok_optimum', 'permintaan', 'keterangan']);
            fputcsv($out, $header, ',', '"', '');
            foreach ($rows as $r) {
                $meta = ['NOT_APPROVED', $r['status'], $data['run']->id, $data['month'],
                    $data['period']['from'], $data['period']['to'], $r['master'], $r['nama_pkm'],
                    $r['kode_kfa'], $r['nama_obat'], $r['satuan'], $r['nomor_lplpo'], $r['tanggal'], $r['expired_date']];
                $line = array_map([BekasiReportingPreviewRules::class, 'spreadsheetText'], $meta);
                foreach (Monthly::MEASURES as $field) {
                    foreach ($sources as $source) {
                        $line[] = $r['preview'] ? ($r['values'][$source][$field] ?? 'NULL') : '';
                    }
                }
                $line[] = $r['preview'] ? ($r['stok_optimum'] ?? 'NULL') : '';
                $line[] = $r['preview'] ? ($r['permintaan'] ?? 'NULL') : '';
                $line[] = BekasiReportingPreviewRules::spreadsheetText($r['reason']);
                fputcsv($out, $line, ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
