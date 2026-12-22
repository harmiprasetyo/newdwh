@extends('newlplpo.layouts.master')

@section('title', 'Review Variasi Permintaan LPLPO Bekasi')

@section('content')
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Review Variasi Permintaan LPLPO Bekasi</h4>
            <p class="text-muted mb-0">Identifikasi variasi nilai permintaan pada item dengan identitas kanonis yang sama.</p>
        </div>
        @if(app('router')->has('newlplpo.bekasi.quality.index'))
            <a href="{{ route('newlplpo.bekasi.quality.index', $run ? ['run' => $run->id] : []) }}" class="btn btn-outline-secondary">Kembali ke review kualitas</a>
        @endif
    </div>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    @if(!$run)
        <div class="alert alert-info">Belum ada effective run.</div>
    @else
        <div class="bq-status mb-3">
            <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
            <span>Effective run #{{ $run->id }} · Snapshot #{{ $run->snapshot_run_id }} vs #{{ $run->compare_run_id }}</span>
            <span class="text-muted">{{ $run->scope }}</span>
        </div>

        <div class="row g-3 mb-3">
            @foreach([
                'Kelompok multivariant' => $summary['multivariant_groups'],
                'Kandidat request-only' => $summary['request_only_candidates'],
                'Kelompok request-only' => $summary['request_only_groups'],
                'Pasangan nol vs positif' => $summary['zero_positive_pair_groups'],
                'Kelompok variasi lain' => $summary['other_multivariant_groups'],
            ] as $label => $value)
                <div class="col-6 col-lg">
                    <div class="card bq-card h-100">
                        <div class="card-body">
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="bq-num">{{ number_format($value, 0, ',', '.') }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="bq-info mb-3">
            <strong>Mode pemeriksaan: read-only.</strong>
            <div class="small">Nilai permintaan nol dan positif tetap ditampilkan apa adanya. Tidak ada kandidat yang dipilih atau digabung. Seluruh flag awal dan status issue tetap dipertahankan.</div>
            <div class="small mt-1">Request-only tanpa master yang valid: {{ $summary['request_only_unmapped_groups'] + $summary['request_only_invalid_master_groups'] }} kelompok.
                Request-only dengan flag DIFFERENT_BATCH: {{ $summary['request_only_different_batch_groups'] }} kelompok.</div>
        </div>

        <div class="card bq-card mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('newlplpo.bekasi.quality.request-variants') }}" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="rv-run">Effective run</label>
                        <select class="form-select" name="run" id="rv-run">
                            @foreach($runs as $entry)
                                <option value="{{ $entry->id }}" @selected($entry->id == $run->id)>#{{ $entry->id }} · {{ $entry->scope }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="rv-pattern">Pola variasi</label>
                        <select class="form-select" name="pattern" id="rv-pattern">
                            @foreach([
                                'REQUEST_ONLY' => 'Seluruh request-only',
                                'ZERO_VS_POSITIVE_PAIR' => 'Nol vs positif',
                                'OTHER_REQUEST_PATTERN' => 'Pola permintaan lain',
                                'OTHER_MULTIVARIANT' => 'Varian selain permintaan',
                                'ALL' => 'Semua multivariant',
                            ] as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['pattern'] ?? 'REQUEST_ONLY') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="rv-map">Mapping saat build</label>
                        <select class="form-select" name="mapping" id="rv-map">
                            <option value="">Semua</option>
                            @foreach(['MAPPED', 'UNMAPPED', 'INVALID_MASTER'] as $status)
                                <option value="{{ $status }}" @selected(($filters['mapping'] ?? '') === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="rv-q">Cari puskesmas/obat/laporan</label>
                        <input type="search" class="form-control" id="rv-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button class="btn btn-primary" type="submit">Filter</button>
                        <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.request-variants', ['run' => $run->id]) }}">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card bq-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h5 class="mb-0">Kelompok variasi</h5>
                    <span class="text-muted small">{{ $groups->total() }} kelompok</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle bq-table mb-0">
                        <thead>
                        <tr>
                            <th>Puskesmas / Mapping</th><th>Obat / Nomor LPLPO</th><th>ED</th>
                            <th>Pola</th><th>Kandidat : Permintaan</th><th>Flag awal / Perbedaan lain</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($groups as $group)
                            <tr>
                                <td>
                                    {{ $group['nama_pkm'] }}
                                    <div class="small text-muted">{{ $group['kode_master'] ?? 'Belum termapping' }}</div>
                                    <span class="badge {{ $group['mapping_status'] === 'MAPPED' ? 'bg-secondary' : 'bg-warning text-dark' }}">{{ $group['mapping_status'] }}</span>
                                </td>
                                <td>{{ $group['nama_obat'] }} <span class="text-muted small">{{ $group['satuan'] }}</span>
                                    <div class="small text-muted">{{ $group['nomor_lplpo'] }}</div>
                                </td>
                                <td class="text-nowrap">{{ $group['expired_date'] ?? 'NULL' }}</td>
                                <td>
                                    <span class="bq-flag">{{ $group['classification'] }}</span>
                                    <div class="small">{{ $group['pattern'] }}</div>
                                </td>
                                <td>
                                    @foreach($group['requests'] as $candidate)
                                        <div class="d-flex justify-content-between gap-3 mb-1">
                                            @if(isset($group['issue_ids'][$candidate['id']]) && app('router')->has('newlplpo.bekasi.quality.show'))
                                                <a href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $group['issue_ids'][$candidate['id']]]) }}">#{{ $candidate['id'] }}</a>
                                            @else
                                                <span>#{{ $candidate['id'] }}</span>
                                            @endif
                                            <span class="text-nowrap">{{ $candidate['value'] ?? 'NULL' }}</span>
                                        </div>
                                    @endforeach
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($group['flags'] as $flag)
                                            <span class="bq-flag">{{ $flag }}</span>
                                        @endforeach
                                    </div>
                                    @if($group['changed_fixed_fields'])
                                        <div class="small text-danger mt-1">{{ implode(', ', $group['changed_fixed_fields']) }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada kelompok sesuai filter.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @include('newlplpo.bekasi.quality.pagination', ['paginator' => $groups])
            </div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3a">
@endpush
