<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiAliasDuplicateRules;
use App\Services\NewLplpo\BekasiAliasDuplicateService;
use App\Services\NewLplpo\BekasiQualityReviewService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class BekasiAliasDuplicateController extends Controller
{
    public function __construct(private BekasiAliasDuplicateService $service)
    {
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate([
            'run' => ['nullable', 'integer', 'min:1'],
            'class' => ['nullable', Rule::in(BekasiAliasDuplicateRules::CLASSES)],
            'master' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $runs = $this->service->runs();
        $run = $filters['run'] ?? $runs->first()?->id;
        if (!$run) {
            return view('newlplpo.bekasi.quality.alias-duplicates', [
                'runs' => $runs, 'run' => null, 'filters' => $filters,
            ]);
        }
        abort_unless($runs->contains('id', $run), 404, 'Effective run tidak ditemukan.');
        $data = $this->service->scan((int) $run);
        $filters['run'] = (int) $run;
        $q = trim($filters['q'] ?? '');
        $filtered = collect($data['rows'])->filter(function ($r) use ($filters, $q) {
            return (empty($filters['class']) || $r['classification'] === $filters['class'])
                && (empty($filters['master']) || $r['master'] === $filters['master'])
                && ($q === '' || mb_stripos(implode(' ', [
                    $r['nama_pkm'], $r['nama_obat'], $r['nomor_lplpo'], implode(' ', $r['codes']),
                ]), $q) !== false);
        })->sort(fn ($a, $b) => [$a['nama_pkm'], $a['nama_obat'], $a['item_id']]
            <=> [$b['nama_pkm'], $b['nama_obat'], $b['item_id']])->values();
        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);
        $rows = new LengthAwarePaginator($filtered->forPage($page, 40), $filtered->count(), 40, $page, [
            'path' => $request->url(), 'query' => $filters,
        ]);
        $masterOptions = collect($data['code_sets'])->unique('master')->sortBy('nama_pkm')->values();
        return view('newlplpo.bekasi.quality.alias-duplicates', [
            'runs' => $runs, 'run' => $data['run'], 'summary' => $data['summary'],
            'rows' => $rows, 'filters' => $filters, 'codeSets' => $data['code_sets'],
            'masterOptions' => $masterOptions, 'coflags' => $data['coflags'],
            'classes' => BekasiAliasDuplicateRules::CLASSES,
        ]);
    }

    public function show(Request $request, int $run, int $item)
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate(['raw_page' => ['nullable', 'integer', 'min:1']]);
        $data = $this->service->scan($run, $item);
        $page = (int) ($filters['raw_page'] ?? 1);
        $raws = collect($data['detail']['raws']);
        $rawRows = new LengthAwarePaginator($raws->forPage($page, 30), $raws->count(), 30, $page, [
            'path' => $request->url(), 'pageName' => 'raw_page',
        ]);
        return view('newlplpo.bekasi.quality.alias-duplicate-show', [
            'run' => $data['run'], 'row' => $data['detail'],
            'rawRows' => $rawRows, 'fields' => BekasiQualityReviewService::FIELDS,
        ]);
    }
}
