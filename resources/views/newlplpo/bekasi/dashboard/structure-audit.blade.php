@extends('newlplpo.layouts.master')
@section('title', 'Audit Struktur LPLPO Bekasi')
@section('content')
<div class="container-fluid py-3 brd-page">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="mb-1">Audit Struktur LPLPO Bekasi</h4>
            <p class="text-muted mb-0">Pemeriksaan snapshot API dan konsistensi effective data.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('newlplpo.bekasi.dashboard.index', ['run' => $effectiveId]) }}">Dashboard LPLPO</a>
    </div>
    <div class="brd-banner mb-3">
        <span class="badge bg-warning text-dark">NOT_APPROVED</span>
        <span class="ms-2">Mode read-only. Audit struktur bukan persetujuan laporan final.</span>
    </div>
    <div class="brd-card p-3 mb-3">
        <div class="d-flex gap-2 mb-3 border-bottom pb-2">
            <a class="brd-tab {{ $tab === 'snapshot' ? 'active' : '' }}" href="{{ route('newlplpo.bekasi.structure-audit.index', ['tab'=>'snapshot']) }}">Snapshot API</a>
            <a class="brd-tab {{ $tab === 'effective' ? 'active' : '' }}" href="{{ route('newlplpo.bekasi.structure-audit.index', ['tab'=>'effective', 'effective'=>$effectiveId]) }}">Effective data</a>
        </div>
        @if($tab === 'snapshot')
            <form method="GET" action="{{ route('newlplpo.bekasi.structure-audit.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="snapshot">
                <div class="col-md-5">
                    <label for="audit-snapshot" class="form-label">Snapshot target</label>
                    <select name="snapshot" id="audit-snapshot" class="form-select">
                        @foreach($snapshots as $entry)
                            <option value="{{ $entry['id'] }}" @selected($entry['id'] == $snapshotId)>#{{ $entry['id'] }} · {{ $entry['scope'] }} · {{ $entry['status'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label for="audit-compare" class="form-label">Snapshot pembanding (opsional)</label>
                    <select name="compare" id="audit-compare" class="form-select">
                        <option value="">Tanpa perbandingan</option>
                        @foreach($snapshots as $entry)
                            <option value="{{ $entry['id'] }}" @selected($entry['id'] == $compareId)>#{{ $entry['id'] }} · {{ $entry['scope'] }} · {{ $entry['status'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto"><button type="submit" class="btn btn-primary" @disabled($snapshots->isEmpty())>Periksa</button></div>
            </form>
        @else
            <form method="GET" action="{{ route('newlplpo.bekasi.structure-audit.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="effective">
                <div class="col-md-8">
                    <label for="audit-effective" class="form-label">Effective run</label>
                    <select name="effective" id="audit-effective" class="form-select">
                        @foreach($effectiveRuns as $entry)
                            <option value="{{ $entry['id'] }}" @selected($entry['id'] == $effectiveId)>#{{ $entry['id'] }} · {{ $entry['scope'] }} · {{ $entry['reporting_status'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto"><button type="submit" class="btn btn-primary" @disabled($effectiveRuns->isEmpty())>Verifikasi</button></div>
            </form>
        @endif
        <div class="brd-muted mt-2">Pilihan menampilkan maksimal 100 run terakhir.</div>
    </div>

    @if($comparisonError)
        <div class="alert alert-warning" role="alert">{{ $comparisonError }}</div>
    @endif
    @if($tab === 'snapshot')
        @if($snapshot)
            <div class="row g-3 mb-3">
                @foreach([
                    'capture_structure'=>'Struktur capture',
                    'status'=>'Status snapshot',
                    'pages'=>'Halaman',
                    'occurrences'=>'Kemunculan API',
                    'distinct_raw'=>'Raw unik',
                    'repeated_raw_occurrences'=>'Kemunculan berulang',
                ] as $field=>$label)
                    <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                        <div class="brd-kpi-label">{{ $label }}</div>
                        <div class="brd-kpi-number">{{ $snapshot[$field] }}</div>
                    </div></div>
                @endforeach
            </div>
            @if(count($snapshot['violations']))
                <div class="alert alert-danger"><strong>Pelanggaran struktur</strong><ul class="mb-0">
                    @foreach($snapshot['violations'] as $violation)<li>{{ $violation }}</li>@endforeach
                </ul></div>
            @endif
            <div class="row g-3">
                <div class="col-xl-6">
                    @include('newlplpo.bekasi.dashboard.audit-result-table', ['heading'=>'Detail snapshot', 'result'=>$snapshot])
                </div>
                <div class="col-xl-6">
                    @if($comparison)
                        @include('newlplpo.bekasi.dashboard.audit-result-table', ['heading'=>'Perbandingan membership raw', 'result'=>$comparison])
                    @else
                        <div class="brd-card p-3"><h5>Perbandingan membership raw</h5><p class="brd-muted mb-0">Pilih pembanding dengan scope dan page limit yang sama. Struktur COMPLETE tidak menjamin membership kedua snapshot identik.</p></div>
                    @endif
                </div>
            </div>
        @else
            <div class="alert alert-info">Belum ada snapshot yang dapat diperiksa.</div>
        @endif
    @else
        @if($effective)
            <div class="row g-3 mb-3">
                @foreach([
                    'verification'=>'Verifikasi struktur',
                    'canonical_membership'=>'Canonical membership',
                    'candidate_count'=>'Kandidat',
                    'review_count'=>'Kandidat review',
                    'quality_issue_count'=>'Temuan kualitas',
                ] as $field=>$label)
                    <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                        <div class="brd-kpi-label">{{ $label }}</div>
                        <div class="brd-kpi-number">{{ $effective[$field] }}</div>
                    </div></div>
                @endforeach
            </div>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <a href="{{ route('newlplpo.bekasi.structure-audit.index', ['tab'=>'snapshot', 'snapshot'=>$effective['snapshot_run_id'], 'compare'=>$effective['compare_run_id']]) }}" class="btn btn-outline-secondary">Perbandingan snapshot sumber</a>
                @if(app('router')->has('newlplpo.bekasi.quality.index'))
                    <a class="btn btn-outline-primary" href="{{ route('newlplpo.bekasi.quality.index', ['run'=>$effectiveId]) }}">Review kualitas data</a>
                @endif
            </div>
            @include('newlplpo.bekasi.dashboard.audit-result-table', ['heading'=>'Detail effective run', 'result'=>$effective])
        @else
            <div class="alert alert-info">Belum ada effective run.</div>
        @endif
    @endif
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-reporting-dashboard.css') }}?v=1.0.3-preview.1">
@endpush
