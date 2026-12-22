@extends('newlplpo.layouts.master')
@section('title', 'Review Kualitas LPLPO Bekasi')

@section('content')
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Review Kualitas Data LPLPO Bekasi</h4>
            <p class="text-muted mb-0">Pemeriksaan kandidat berdasarkan snapshot dan sumber transaksi.</p>
        </div>
       @if(app('router')->has('newlplpo.bekasi.monitoring.index'))
            <a href="{{ route('newlplpo.bekasi.monitoring.index') }}" class="btn btn-outline-secondary">Monitoring &amp; Mapping Faskes</a>
        @endif
    </div>

    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @if(!$run)
        <div class="alert alert-info">Belum ada effective run. Jalankan build effective terlebih dahulu.</div>
    @else
        <div class="bq-status mb-3">
            <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
            <span>Effective run #{{ $run->id }} · Snapshot #{{ $run->snapshot_run_id }} vs #{{ $run->compare_run_id }}</span>
            <span class="text-muted">{{ $run->scope }}</span>
        </div>
        <div class="row g-3 mb-3">
            @foreach([
                'Kemunculan API' => $overview['occurrences'],
                'Kandidat transaksi' => $overview['candidates'],
                'Kandidat dengan flag' => $overview['review_candidates'],
                'Temuan OPEN' => $overview['open_issues'],
                'Temuan dengan catatan' => $overview['noted_issues'],
            ] as $label => $count)
                <div class="col-6 col-md">
                    <div class="card bq-card h-100">
                        <div class="card-body">
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="bq-num">{{ number_format($count, 0, ',', '.') }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="row g-3 mb-3">
            <div class="col-xl-5">
                <div class="card bq-card h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Distribusi temuan</h5>
                        @foreach($overview['by_type'] as $type => $count)
                            <div class="bq-issue-row">
                                <a href="{{ route('newlplpo.bekasi.quality.index', ['run' => $run->id, 'type' => $type]) }}">{{ $type }}</a>
                                <strong>{{ number_format($count, 0, ',', '.') }}</strong>
                                <progress class="bq-progress" value="{{ $count }}" max="{{ max(1, $overview['issue_count']) }}" aria-label="{{ $type }}"></progress>
                            </div>
                        @endforeach
                        <div class="small text-muted">Satu kandidat dapat memiliki beberapa temuan. Klik jenis temuan untuk memfilter daftar.</div>
                    </div>
                </div>
            </div>
            <div class="col-xl-7">
                <div class="card bq-card h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Filter temuan</h5>
                        <form method="GET" action="{{ route('newlplpo.bekasi.quality.index') }}" class="row g-3">
                            <div class="col-lg-6">
                                <label class="form-label" for="bq-run">Effective run</label>
                                <select class="form-select" name="run" id="bq-run">
                                    @foreach($runs as $entry)
                                        <option value="{{ $entry->id }}" @selected($entry->id == $run->id)>#{{ $entry->id }} · {{ $entry->scope }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label" for="bq-type">Jenis temuan</label>
                                <select class="form-select" name="type" id="bq-type">
                                    <option value="">Semua jenis</option>
                                    @foreach($types as $type)
                                        <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label" for="bq-search">Cari puskesmas, obat, nomor laporan</label>
                                <input type="search" class="form-control" name="q" id="bq-search" value="{{ $filters['q'] ?? '' }}" maxlength="120">
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label" for="bq-notes">Catatan pemeriksaan</label>
                                <select class="form-select" name="notes" id="bq-notes">
                                    <option value="">Semua</option>
                                    <option value="without" @selected(($filters['notes'] ?? '') === 'without')>Belum ada</option>
                                    <option value="with" @selected(($filters['notes'] ?? '') === 'with')>Sudah ada</option>
                                </select>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary" type="submit">Terapkan filter</button>
                                <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.index', ['run' => $run->id]) }}">Reset filter</a>
                            </div>
                        </form>
                        <div class="bq-info mt-3">
                            <strong>Canonical membership: {{ $overview['canonical_membership'] }}</strong>
                            <div class="small">Catatan pemeriksaan tidak mengubah kandidat, status temuan atau persetujuan pelaporan.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card bq-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h5 class="mb-0">Daftar temuan</h5>
                    <span class="text-muted small">{{ $issues->firstItem() ?? 0 }}–{{ $issues->lastItem() ?? 0 }} dari {{ number_format($issues->total(), 0, ',', '.') }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle bq-table mb-0">
                        <thead><tr>
                            <th>Issue / Item</th><th>Puskesmas</th><th>Obat / BMHP</th><th>ED</th>
                            <th>Jenis temuan</th><th>Severity</th><th>Status</th><th>Catatan</th><th>Aksi</th>
                        </tr></thead>
                        <tbody>
                        @forelse($issues as $row)
                            @php($c = json_decode($row->details, true)['candidate'] ?? [])
                            <tr>
                                <td class="text-nowrap">#{{ $row->id }} / {{ $row->effective_item_id ?? '—' }}</td>
                                <td>{{ $row->nama_pkm ?? $c['nama_pkm'] ?? '—' }}<div class="small text-muted">{{ $row->kodeMasterFaskes ?? $c['kodeMasterFaskes'] ?? 'Belum termapping' }}</div></td>
                                <td>{{ $row->nama_obat ?? $c['nama_obat'] ?? '—' }}<div class="small text-muted">{{ $row->nomor_lplpo ?? $c['nomor_lplpo'] ?? '—' }}</div></td>
                                <td class="text-nowrap">{{ $row->expired_date ?? $c['expired_date'] ?? '—' }}</td>
                                <td><span class="bq-flag">{{ $row->issue_code }}</span></td>
                                <td><span class="badge {{ $row->severity === 'HIGH' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $row->severity }}</span></td>
                                <td>{{ $row->status }}</td>
                                <td>{{ $row->note_count }}</td>
                                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $row->id]) }}">Periksa</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada temuan sesuai filter.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @include('newlplpo.bekasi.quality.pagination', ['paginator' => $issues])
            </div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3a">
@endpush
