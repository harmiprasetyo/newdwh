<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiQualityReviewService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BekasiQualityReviewController extends Controller
{
    public function __construct(private BekasiQualityReviewService $service)
    {
    }

    private function requireAdministrator(Request $request): void
    {
        // Uses the same administrator group as the supplied routes/web.php.
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);
    }

    public function index(Request $request)
    {
        $this->requireAdministrator($request);
        $filters = $request->validate([
            'run' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', 'string', Rule::in(BekasiQualityReviewService::TYPES)],
            'q' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', Rule::in(['with', 'without'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $runs = $this->service->runs();
        $id = $filters['run'] ?? $runs->first()?->id;
        $types = BekasiQualityReviewService::TYPES;
        if (!$id) {
            return view('newlplpo.bekasi.quality.index', compact('runs', 'types', 'filters') + [
                'run' => null, 'overview' => null, 'issues' => null,
            ]);
        }
        $run = $this->service->run((int) $id);
        $filters['run'] = $run->id;
        // Do not append page to the filters, paginator manages it.
        unset($filters['page']);
        $overview = $this->service->overview($run);
        $issues = $this->service->issues((int) $id, $filters);

        return view('newlplpo.bekasi.quality.index', compact('runs', 'run', 'overview', 'issues', 'types', 'filters'));
    }

    public function show(Request $request, int $run, int $issue)
    {
        $this->requireAdministrator($request);
        $data = $request->validate([
            'candidate' => ['nullable', 'integer', 'min:1'],
            'member_page' => ['nullable', 'integer', 'min:1'],
            'note_page' => ['nullable', 'integer', 'min:1'],
        ]);
        $run = $this->service->run($run);
        $issue = $this->service->issue((int) $run->id, $issue);
        $items = $this->service->relatedItems($issue);
        $selectedId = $data['candidate'] ?? $issue->effective_item_id;
        $selected = $selectedId === null ? null : $items->firstWhere('id', $selectedId);
        abort_if($selectedId !== null && !$selected, 404, 'Kandidat berada di luar kelompok ini.');
        $members = $selected ? $this->service->members($issue, (int) $selected->id) : null;
        $notes = $this->service->notes($issue)->appends($selected ? ['candidate' => $selected->id] : []);
        $groupIssues = $this->service->groupIssues((int) $run->id, $items);
        $changes = BekasiQualityReviewService::changedFields($items);
        $fields = BekasiQualityReviewService::FIELDS;
        $noteTypes = BekasiQualityReviewService::NOTE_TYPES;
        $details = json_decode($issue->details, true, 512, JSON_THROW_ON_ERROR);

        return view('newlplpo.bekasi.quality.show', compact(
            'run', 'issue', 'items', 'selected', 'members', 'notes', 'fields', 'changes', 'noteTypes', 'details', 'groupIssues'
        ));
    }

    public function raw(Request $request, int $run, int $issue, int $member)
    {
        $this->requireAdministrator($request);
        $issue = $this->service->issue($run, $issue);
        $raw = $this->service->raw($issue, $member);

        // JSON response is data, not executable HTML or a direct URL into the raw table.
        return response()->json([
            'raw_id' => $raw->raw_id,
            'payload_hash' => $raw->payload_hash,
            'payload' => json_decode($raw->payload, true, 512, JSON_THROW_ON_ERROR),
        ], 200, ['Cache-Control' => 'private, no-store'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function store(Request $request, int $run, int $issue)
    {
        $this->requireAdministrator($request);
        if (is_string($request->input('note'))) {
            $request->merge(['note' => trim($request->input('note'))]);
        }
        $data = $request->validate([
            'note_type' => ['required', 'string', Rule::in(array_keys(BekasiQualityReviewService::NOTE_TYPES))],
            'note' => ['required', 'string', 'min:5', 'max:2000'],
            'request_token' => ['required', 'uuid'],
        ]);
        $actor = (string) $request->user()->getAuthIdentifier();
        abort_if($actor === '' || mb_strlen($actor) > 191, 403, 'Identitas reviewer tidak valid.');
        $this->service->addNote($run, $issue, $actor, $data);

        return redirect()->route('newlplpo.bekasi.quality.show', ['run' => $run, 'issue' => $issue])
            ->with('quality_success', 'Catatan disimpan. Status temuan tetap OPEN; dataset belum disetujui.');
    }
}
