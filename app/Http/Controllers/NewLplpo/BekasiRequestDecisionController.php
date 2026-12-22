<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiQualityReviewService;
use App\Services\NewLplpo\BekasiRequestDecisionService;
use App\Services\NewLplpo\BekasiRequestVariantService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BekasiRequestDecisionController extends Controller
{
    public function __construct(
        private BekasiRequestDecisionService $service,
        private BekasiRequestVariantService $variants
    ) {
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
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['PENDING', 'PRECHECK_BLOCKED', 'SELECTED_RECHECK'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $runs = $this->variants->runs();
        $runId = $filters['run'] ?? $runs->first()?->id;
        if (!$runId) {
            return view('newlplpo.bekasi.quality.request-decisions', [
                'runs' => $runs, 'run' => null, 'data' => null, 'groups' => null, 'filters' => $filters,
            ]);
        }
        abort_unless($runs->contains('id', $runId), 404, 'Effective run tidak ditemukan.');
        $data = $this->service->list((int) $runId);
        $filters['run'] = (int) $runId;
        $query = trim($filters['q'] ?? '');
        $selected = collect($data['groups'])->filter(function ($g) use ($filters, $query) {
            return (empty($filters['status']) || $g['status'] === $filters['status'])
                && ($query === '' || mb_stripos(implode(' ', [
                    $g['nama_pkm'], $g['nama_obat'], $g['nomor_lplpo'],
                ]), $query) !== false);
        })->values();
        $page = (int) ($filters['page'] ?? 1);
        unset($filters['page']);
        $groups = new LengthAwarePaginator($selected->forPage($page, 25), $selected->count(), 25, $page, [
            'path' => $request->url(), 'query' => $filters,
        ]);
        return view('newlplpo.bekasi.quality.request-decisions', [
            'runs' => $runs, 'run' => $data['run'], 'data' => $data, 'groups' => $groups, 'filters' => $filters,
        ]);
    }

    public function show(Request $request, int $run, string $hash)
    {
        $this->authorizeAdmin($request);
        $detail = $this->service->detail($run, $hash);
        return view('newlplpo.bekasi.quality.request-decision-show', [
            'detail' => $detail,
            'history' => $this->service->history($run, $hash),
            'requestToken' => (string) Str::uuid(),
            'fields' => BekasiQualityReviewService::FIELDS,
        ]);
    }

    public function store(Request $request, int $run, string $hash)
    {
        $this->authorizeAdmin($request);
        foreach (['reason', 'evidence_ref'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['SELECT_ONE', 'REVOKE'])],
            'candidate_id' => ['required_if:action,SELECT_ONE', 'prohibited_if:action,REVOKE', 'nullable', 'integer', 'min:1'],
            'expected_previous_id' => ['required', 'integer', 'min:0'],
            'fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'request_token' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence_ref' => ['required', 'string', 'min:3', 'max:255'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $actor = (string) $request->user()->getAuthIdentifier();
        abort_unless($actor !== '' && mb_strlen($actor) <= 191, 403, 'Identitas reviewer tidak valid.');
        $result = $this->service->record($run, $hash, $actor, $data);

        return redirect()->route('newlplpo.bekasi.quality.request-decisions.show', [
            'run' => $run, 'hash' => $hash,
        ])->with('request_decision_message', ($result['reused'] ? 'Keputusan sudah tercatat' : 'Keputusan tersimpan')
            . ' (#' . $result['id'] . '). Dataset tetap NOT_APPROVED.');
    }
}
