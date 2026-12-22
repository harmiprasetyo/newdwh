<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiRequestVariantService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class BekasiRequestVariantController extends Controller
{
    public function __construct(private BekasiRequestVariantService $service)
    {
    }

    public function index(Request $request)
    {
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);
        $filters = $request->validate([
            'run' => ['nullable', 'integer', 'min:1'],
            'pattern' => ['nullable', 'string', Rule::in([
                'ALL', 'REQUEST_ONLY', 'ZERO_VS_POSITIVE_PAIR', 'OTHER_REQUEST_PATTERN', 'OTHER_MULTIVARIANT',
            ])],
            'mapping' => ['nullable', 'string', Rule::in(['MAPPED', 'UNMAPPED', 'INVALID_MASTER'])],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $runs = $this->service->runs();
        $runId = $filters['run'] ?? $runs->first()?->id;
        if (!$runId) {
            return view('newlplpo.bekasi.quality.request-variants', [
                'runs' => $runs, 'run' => null, 'summary' => null, 'groups' => null, 'filters' => $filters,
            ]);
        }
        abort_unless($runs->contains('id', $runId), 404, 'Effective run tidak ditemukan.');

        $result = $this->service->scan((int) $runId);
        $filters['run'] = (int) $runId;
        $filters['pattern'] = $filters['pattern'] ?? 'REQUEST_ONLY';
        $selected = collect($result['groups'])->filter(function ($g) use ($filters) {
            $pattern = $filters['pattern'];
            if ($pattern === 'REQUEST_ONLY' && $g['classification'] !== 'REQUEST_ONLY_VARIANT') {
                return false;
            }
            if (!in_array($pattern, ['ALL', 'REQUEST_ONLY'], true) && $g['pattern'] !== $pattern) {
                return false;
            }
            if (!empty($filters['mapping']) && $g['mapping_status'] !== $filters['mapping']) {
                return false;
            }
            $q = trim($filters['q'] ?? '');
            if ($q !== '' && mb_stripos(implode(' ', [$g['nama_pkm'], $g['nama_obat'], $g['nomor_lplpo']]), $q) === false) {
                return false;
            }
            return true;
        })->values();

        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);
        $groups = new LengthAwarePaginator($selected->forPage($page, 30), $selected->count(), 30, $page, [
            'path' => $request->url(),
            'query' => $filters,
        ]);
        return view('newlplpo.bekasi.quality.request-variants', [
            'runs' => $runs, 'run' => $result['run'], 'summary' => $result['summary'],
            'groups' => $groups, 'filters' => $filters,
        ]);
    }
}
