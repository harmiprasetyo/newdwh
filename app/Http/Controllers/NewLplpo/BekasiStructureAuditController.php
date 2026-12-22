<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiEffectiveAuditService;
use App\Services\NewLplpo\BekasiSnapshotAuditService;
use Illuminate\Http\Request;
use RuntimeException;

final class BekasiStructureAuditController extends Controller
{
    public function __construct(
        private BekasiSnapshotAuditService $snapshots,
        private BekasiEffectiveAuditService $effective
    ) {
    }

    public function index(Request $request)
    {
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);

        $filters = $request->validate([
            'snapshot' => ['nullable', 'integer', 'min:1'],
            'compare' => ['nullable', 'integer', 'min:1'],
            'effective' => ['nullable', 'integer', 'min:1'],
            'tab' => ['nullable', 'in:snapshot,effective'],
        ]);

        $tab = $filters['tab'] ?? 'snapshot';
        $snapshots = collect($this->snapshots->recent(null, 100));
        $effectiveRuns = collect($this->effective->recent(100));

        $effectiveId = $filters['effective'] ?? ($effectiveRuns->first()['id'] ?? null);
        $snapshotId = $filters['snapshot'] ?? ($snapshots->first()['id'] ?? null);
        $compareId = $filters['compare'] ?? null;

        $snapshot = $effective = $comparison = null;
        $comparisonError = null;

        // Run only the audit displayed by the active tab; never run import/build.
        if ($tab === 'snapshot' && $snapshotId !== null) {
            abort_unless($snapshots->contains('id', $snapshotId), 404, 'Snapshot tidak ada dalam 100 run terakhir.');
            $snapshot = $this->snapshots->inspect((int) $snapshotId);
            if ($compareId !== null) {
                abort_unless($snapshots->contains('id', $compareId), 404, 'Snapshot pembanding tidak ditemukan.');
                try {
                    $comparison = $this->snapshots->compare((int) $compareId, (int) $snapshotId);
                } catch (RuntimeException $e) {
                    // Expected precondition failure (e.g. partial/different scope).
                    // Log the exact server-side detail; do not expose SQL or file paths.
                    report($e);
                    $comparisonError = 'Perbandingan belum dapat dilakukan. Pilih dua snapshot berbeda yang CAPTURED, berstruktur COMPLETE, dan memiliki scope serta limit yang sama.';
                }
            }
        }

        if ($tab === 'effective' && $effectiveId !== null) {
            abort_unless($effectiveRuns->contains('id', $effectiveId), 404, 'Effective run tidak ada dalam 100 run terakhir.');
            $effective = $this->effective->verify((int) $effectiveId);
        }

        return view('newlplpo.bekasi.dashboard.structure-audit', compact(
            'tab', 'snapshots', 'effectiveRuns', 'snapshotId', 'effectiveId', 'compareId',
            'snapshot', 'effective', 'comparison', 'comparisonError'
        ));
    }
}
