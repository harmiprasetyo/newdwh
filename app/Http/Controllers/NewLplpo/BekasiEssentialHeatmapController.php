<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiEssentialHeatmapRules as Rules;
use App\Services\NewLplpo\BekasiEssentialHeatmapService as Heatmap;
use App\Services\NewLplpo\BekasiReportingAccess;
use App\Services\NewLplpo\BekasiAutomaticDatasetSelector as Dataset;
use App\Services\NewLplpo\BekasiReportingPreviewRules;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class BekasiEssentialHeatmapController extends Controller
{
    private const INDEX = 'newlplpo.bekasi.heatmap.index';
    private const MAX_EXPORT_CELLS = 50000;

    public function __construct(
        private Heatmap $heatmap,
        private BekasiReportingAccess $access,
        private Dataset $datasets
    )
    {
    }

    private function context(Request $request): array
    {
        // Resolve user scope BEFORE exposing dataset lists or any drug/stock data.
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from_month' => ['nullable', 'date_format:Y-m'],
            'to_month' => ['nullable', 'date_format:Y-m'],
            'province' => ['nullable', Rule::in(['32'])],
            'city' => ['nullable', Rule::in(['3275'])],
            'faskes' => ['nullable', 'string', 'max:40'],
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $access = $this->access->scope($request->user(), $filters['faskes'] ?? null);
        $timeline = $access['locked'];
        $masterReady = $this->heatmap->masterReady();
        // The incoming run parameter is deliberately ignored.
        $catalog = $masterReady ? $this->datasets->catalog() : [];
        $hasCatalog = $catalog !== [];
        $search = trim($filters['q'] ?? '');

        $context = compact('hasCatalog', 'access', 'timeline', 'masterReady', 'search', 'filters');
        if (!$hasCatalog || !$masterReady) {
            return $context;
        }

        // Facility accounts keep a per-month axis and are locked to their faskes.
        $periods = $this->heatmap->automaticPeriods($catalog, $timeline, $filters);
        $columns = $this->heatmap->columns($access, $periods);
        $drugs = $this->heatmap->drugs($periods, $search);
        $params = [
            'province' => '32', 'city' => '3275',
            'faskes' => $access['selected'], 'q' => $search,
        ];
        if ($timeline) {
            $params += ['from_month' => $periods['from'], 'to_month' => $periods['to']];
        } else {
            $params['month'] = $periods['from'];
        }

        return $context + compact('periods', 'columns', 'drugs', 'params');
    }

    public function index(Request $request)
    {
        $data = $this->context($request);

        if ($data['hasCatalog'] && $data['masterReady']) {
            $total = count($data['drugs']);
            $page = min((int) ($data['filters']['page'] ?? 1),
                max(1, (int) ceil($total / Heatmap::PER_PAGE)));
            $visible = array_slice($data['drugs'], ($page - 1) * Heatmap::PER_PAGE, Heatmap::PER_PAGE);
            $quantities = $visible !== [] ? $this->heatmap->automaticQuantities(
                $data['periods'], $data['access'], array_column($visible, 'obat_id')
            ) : [];

            $matrix = Heatmap::matrix($visible, $data['columns'], $quantities);
            $data['rows'] = new LengthAwarePaginator(
                $matrix['rows'], $total, Heatmap::PER_PAGE, $page,
                ['path' => route(self::INDEX), 'query' => $data['params']]
            );
            $data['counts'] = $matrix['counts'];
            $data['totalDrugs'] = $total;
            unset($data['drugs']);
        }

        return response()->view('newlplpo.bekasi.heatmap.index', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request)
    {
        $data = $this->context($request); // Same scope and role rules as index.
        abort_unless($data['hasCatalog'] && $data['masterReady'], 404, 'Data heatmap belum tersedia.');
        abort_if(count($data['drugs']) * count($data['columns']) > self::MAX_EXPORT_CELLS,
            422, 'Maksimal 50.000 sel per ekspor. Persempit filter obat atau periode.');

        $quantities = $data['drugs'] !== [] ? $this->heatmap->automaticQuantities(
            $data['periods'], $data['access'], array_column($data['drugs'], 'obat_id')
        ) : [];
        $filename = 'Heatmap_Esensial_Bekasi_' . $data['periods']['from'] . '_'
            . $data['periods']['to'] . '.csv';

        return response()->streamDownload(function () use ($data, $quantities) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'effective_run', 'mode_data', 'bulan', 'cakupan_mulai', 'cakupan_sampai',
                'cakupan_parsial', 'kode_faskes', 'puskesmas', 'obat_id', 'kode_kfa', 'nama_obat',
                'satuan', 'stok_minimal_kota', 'stok_optimum_kota', 'sisa_stok_terhitung',
                'persentase_selisih_minimal', 'status', 'keterangan',
            ], ',', '"', '');

            foreach ($data['drugs'] as $drug) {
                $cells = Heatmap::cells($drug, $data['columns'], $quantities);
                foreach ($data['columns'] as $index => $column) {
                    $period = $data['periods']['selected'][$column['month']];
                    $cell = $cells[$index];
                    $master = $data['access']['masters']->get($column['master']);
                    $prefix = array_map([BekasiReportingPreviewRules::class, 'spreadsheetText'], [
                        $period['run_id'], 'PREVIEW_ONLY', $column['month'], $period['from'], $period['to'],
                        $period['run_id'] === null ? '' : ($period['partial'] ? 'YA' : 'TIDAK'), $column['master'], $master?->namaFaskes,
                        $drug['obat_id'], $drug['kfa'], $drug['name'], $drug['unit'],
                    ]);
                    fputcsv($out, array_merge($prefix, [
                        $cell['minimum'], $cell['optimum'], $cell['closing'], $cell['percentage'],
                        Rules::LABELS[$cell['status']],
                        BekasiReportingPreviewRules::spreadsheetText($cell['reason']),
                    ]), ',', '"', '');
                }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
