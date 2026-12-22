<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiReportingDashboardService;
use App\Services\NewLplpo\BekasiReportingPreviewRules as Preview;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BekasiReportingDashboardController extends Controller
{
    public function __construct(private BekasiReportingDashboardService $service)
    {
    }

    private function authorizeAdmin(Request $request): void
    {
        // Until role-specific regional authorization is explicitly configured,
        // only the same administrator group as the quality review may see this preview.
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'run' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'province' => ['nullable', Rule::in([Preview::PROVINCE])],
            'city' => ['nullable', Rule::in([Preview::CITY])],
            'faskes' => ['nullable', 'string', 'max:40'],
            'tab' => ['nullable', Rule::in(['coverage', 'reports', 'items'])],
            'source' => ['nullable', Rule::in(['ALL', 'RUTIN', 'PROGRAM', 'JKN'])],
            'quality' => ['nullable', Rule::in(['preview', 'withheld'])],
            'report' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $filters['province'] = Preview::PROVINCE;
        $filters['city'] = Preview::CITY;
        $filters['tab'] = $filters['tab'] ?? 'coverage';
        $filters['source'] = $filters['source'] ?? 'ALL';
        return $filters;
    }

    private function itemRows(array $data, array $filters)
    {
        $report = $filters['report'] ?? null;
        if ($report && !collect($data['reports'])->contains('key', $report)) {
            throw ValidationException::withMessages(['report' => 'Identitas laporan di luar scope filter terpilih.']);
        }
        $q = trim($filters['q'] ?? '');
        return collect($data['rows'])->filter(function ($r) use ($filters, $q, $report) {
            $quality = $filters['quality'] ?? '';
            if (($quality === 'preview' && !$r['preview']) || ($quality === 'withheld' && $r['preview'])
                || ($report && $r['report_key'] !== $report)) {
                return false;
            }
            return $q === '' || mb_stripos(implode(' ', [
                $r['nama_pkm'], $r['nomor_lplpo'], $r['nama_obat'], $r['kode_kfa'] ?? '',
                implode(' ', $r['codes']),
            ]), $q) !== false;
        })->sort(fn ($a, $b) => ($b['tanggal'] <=> $a['tanggal'])
            ?: ($a['nama_pkm'] <=> $b['nama_pkm']) ?: ($a['nomor_lplpo'] <=> $b['nomor_lplpo'])
            ?: ($a['nama_obat'] <=> $b['nama_obat']) ?: ($a['item_id'] <=> $b['item_id']))->values();
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $filters = $this->filters($request);
        $runs = $this->service->runs();
        $runId = $filters['run'] ?? $runs->first()?->id;
        if (!$runId) {
            return view('newlplpo.bekasi.dashboard.index', ['runs' => $runs, 'data' => null]);
        }

        $filters['run'] = (int) $runId;
        $data = $this->service->scan((int) $runId, $filters);
        $filters = $data['filters'];
        $tab = $filters['tab'];
        $q = trim($filters['q'] ?? '');

        if ($tab === 'items') {
            $selected = $this->itemRows($data, $filters);
        } else {
            $selected = collect($data[$tab])->filter(function ($r) use ($q, $tab) {
                return $q === '' || mb_stripos(implode(' ', [
                    $r['nama_pkm'], $r['master'] ?? '',
                    $tab === 'reports' ? $r['nomor_lplpo'] . ' ' . implode(' ', $r['codes']) : '',
                ]), $q) !== false;
            })->values();
        }

        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);
        $perPage = 25;
        $rows = new LengthAwarePaginator(
            $selected->forPage($page, $perPage), $selected->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $filters]
        );
        return view('newlplpo.bekasi.dashboard.index', [
            'runs' => $runs, 'data' => $data, 'filters' => $filters, 'rows' => $rows,
            'quantityFields' => Preview::QUANTITIES,
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizeAdmin($request);
        $filters = $this->filters($request);
        if (empty($filters['run'])) {
            throw ValidationException::withMessages(['run' => 'Effective run wajib dipilih untuk export.']);
        }
        $data = $this->service->scan((int) $filters['run'], $filters);
        $rows = $this->itemRows($data, $data['filters']);
        $run = $data['run'];
        $file = 'LPLPO_Bekasi_PREVIEW_NOT_APPROVED_run-' . $run->id . '_'
            . $data['filters']['from'] . '_' . $data['filters']['to'] . '.csv';

        return response()->streamDownload(function () use ($rows, $run, $data) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            $header = [
                'reporting_status', 'row_status', 'effective_run_id', 'snapshot_run_id',
                'filter_from', 'filter_to', 'provinsi', 'kabupaten_kota', 'kode_master',
                'kode_master_saat_build', 'mapping_status', 'puskesmas', 'nomor_lplpo', 'tanggal', 'item_id',
                'kode_kfa', 'nama_obat', 'satuan', 'ed', 'kode_sarana', 'blockers',
            ];
            fputcsv($out, array_merge($header, array_keys(Preview::QUANTITIES)), ',', '"', '');
            foreach ($rows as $r) {
                $meta = [
                    'NOT_APPROVED', $r['preview'] ? 'PREVIEW_ONLY' : 'WITHHELD',
                    $run->id, $run->snapshot_run_id, $data['filters']['from'], $data['filters']['to'],
                    'Jawa Barat', 'Kota Bekasi', $r['master'], $r['master_at_build'],
                    $r['mapping_ok'] ? 'MAPPED' : 'REVIEW', $r['nama_pkm'], $r['nomor_lplpo'],
                    $r['tanggal'], $r['item_id'], $r['kode_kfa'], $r['nama_obat'],
                    $r['satuan'], $r['expired_date'], implode(' | ', $r['codes']), implode(' | ', $r['blockers']),
                ];
                // Preserve exact numbers, use literal NULL for supplied NULL,
                // and blanks for all withheld values (not zero).
                $quantities = array_map(fn ($v) => !$r['preview'] ? '' : ($v ?? 'NULL'), $r['quantities']);
                // Decimal operands were validated; sisa is SQL decimal arithmetic.
                fputcsv($out, array_merge(array_map([Preview::class, 'spreadsheetText'], $meta), $quantities), ',', '"', '');
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
