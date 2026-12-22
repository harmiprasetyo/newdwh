@extends('newlplpo.layouts.master')
@section('title', 'Keputusan Manual Variasi Permintaan Bekasi')

@section('content')
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Keputusan Manual Variasi Permintaan</h4>
            <p class="text-muted mb-0">Pilih satu kandidat hanya berdasarkan bukti transaksi yang telah diperiksa.</p>
        </div>
        <a class="btn btn-outline-secondary align-self-start" href="{{ route('newlplpo.bekasi.quality.request-variants', $run ? ['run' => $run->id] : []) }}">Kembali ke variasi permintaan</a>
    </div>
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if(!$run)
        <div class="alert alert-info">Belum ada effective run.</div>
    @else
        <div class="bq-status mb-3">
            <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
            <span>Effective run #{{ $run->id }} · {{ $run->scope }}</span>
        </div>
        <div class="row g-3 mb-3">
            @foreach([
                'Pasangan nol vs positif' => count($data['groups']),
                'Belum dicatat (termasuk diblokir)' => count($data['groups']) - $data['recorded_selected'],
                'Terblokir pada pemeriksaan awal' => $data['precheck_blocked'],
                'Pilihan tercatat (perlu cek ulang)' => $data['recorded_selected'],
                'Histori keputusan' => $data['event_count'],
            ] as $label => $value)
                <div class="col-6 col-lg">
                    <div class="card bq-card h-100"><div class="card-body">
                        <div class="small text-muted">{{ $label }}</div>
                        <div class="bq-num">{{ number_format($value, 0, ',', '.') }}</div>
                    </div></div>
                </div>
            @endforeach
        </div>
        <div class="bq-info mb-3">
            Nol dan positif sama-sama dapat dipilih. Daftar ini hanya pemeriksaan awal; validitas mapping terkini, lineage dan integritas kandidat diperiksa pada halaman detail dan saat menyimpan. Tidak ada penggabungan stok atau perubahan persetujuan laporan.
        </div>
        <div class="card bq-card mb-3"><div class="card-body">
            <form class="row g-3 align-items-end" method="GET" action="{{ route('newlplpo.bekasi.quality.request-decisions.index') }}">
                <div class="col-md-4">
                    <label for="rd-run" class="form-label">Effective run</label>
                    <select name="run" id="rd-run" class="form-select">
                        @foreach($runs as $entry)
                            <option value="{{ $entry->id }}" @selected($entry->id == $run->id)>#{{ $entry->id }} · {{ $entry->scope }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="rd-status" class="form-label">Status awal</label>
                    <select name="status" id="rd-status" class="form-select">
                        <option value="">Semua</option>
                        @foreach(['PENDING' => 'Belum dipilih', 'PRECHECK_BLOCKED' => 'Diblokir awal', 'SELECTED_RECHECK' => 'Pilihan tercatat'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="rd-q" class="form-label">Puskesmas / obat / laporan</label>
                    <input class="form-control" id="rd-q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button class="btn btn-primary">Filter</button>
                    <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.request-decisions.index', ['run' => $run->id]) }}">Reset</a>
                </div>
            </form>
        </div></div>
        <div class="card bq-card"><div class="card-body">
            <h5>Kelompok variasi</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle bq-table">
                    <thead><tr><th>Puskesmas</th><th>Obat / Laporan</th><th>ED</th><th>Item : permintaan</th><th>Status awal / keputusan terakhir</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @forelse($groups as $g)
                        <tr>
                            <td>{{ $g['nama_pkm'] }}<div class="text-muted small">{{ $g['kode_master'] ?? 'Belum termapping' }}</div></td>
                            <td>{{ $g['nama_obat'] }} <span class="text-muted small">{{ $g['satuan'] }}</span><div class="text-muted small">{{ $g['nomor_lplpo'] }}</div></td>
                            <td>{{ $g['expired_date'] ?? 'NULL' }}</td>
                            <td>
                                @foreach($g['requests'] as $c)
                                    <div class="d-flex justify-content-between gap-3"><span>#{{ $c['id'] }}</span><span>{{ $c['value'] ?? 'NULL' }}</span></div>
                                @endforeach
                            </td>
                            <td>
                                <span class="badge {{ $g['status'] === 'PRECHECK_BLOCKED' ? 'bg-danger' : 'bg-secondary' }}">{{ $g['status'] }}</span>
                                @if($g['precheck'])
                                    <div class="small text-danger">{{ implode(', ', $g['precheck']) }}</div>
                                @endif
                                @if($g['latest'])
                                    <div class="small">Event #{{ $g['latest']->id }} · {{ $g['latest']->action }}</div>
                                    @if($g['latest']->action === 'SELECT_ONE')
                                        <div class="small">Item #{{ $g['latest']->chosen_item_id }} · {{ $g['latest']->chosen_request }}</div>
                                    @endif
                                @endif
                            </td>
                            <td><a class="btn btn-outline-primary btn-sm" href="{{ route('newlplpo.bekasi.quality.request-decisions.show', ['run' => $run->id, 'hash' => $g['canonical_item_hash']]) }}">Periksa</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada kelompok sesuai filter.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('newlplpo.bekasi.quality.pagination', ['paginator' => $groups])
        </div></div>
    @endif
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3b2">
@endpush
