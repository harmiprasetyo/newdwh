@extends('newlplpo.layouts.master')
@section('title', 'Detail Keputusan Variasi Permintaan Bekasi')
@section('content')
@php
    $run = $detail['run'];
    $first = $detail['items'][0];
    $latest = $detail['latest'];
    $editable = $run->status === 'CANDIDATE' && $run->reporting_status === 'NOT_APPROVED';
    $canSelect = $editable && !$detail['active'] && !$detail['blockers'];
    $canRevoke = $editable && $detail['active'];
    $action = $canRevoke ? 'REVOKE' : 'SELECT_ONE';
@endphp
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Detail Keputusan Variasi Permintaan</h4>
            <p class="text-muted mb-0">{{ $first->nama_pkm }} · {{ $first->nama_obat }} · {{ $first->satuan }}</p>
        </div>
        <a class="btn btn-outline-secondary align-self-start" href="{{ route('newlplpo.bekasi.quality.request-decisions.index', ['run' => $run->id]) }}">Kembali ke daftar</a>
    </div>
    @if(session('request_decision_message'))
        <div class="alert alert-success">{{ session('request_decision_message') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="bq-status mb-3">
        <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
        <span>Run #{{ $run->id }}</span>
        <span class="badge {{ in_array($detail['status'], ['STALE','BLOCKED'], true) ? 'bg-danger' : 'bg-secondary' }}">{{ $detail['status'] }}</span>
        <span>{{ $run->scope }}</span>
    </div>
    <div class="card bq-card mb-3"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-md-3">Nomor LPLPO</dt><dd class="col-md-9">{{ $first->nomor_lplpo }}</dd>
            <dt class="col-md-3">Tanggal</dt><dd class="col-md-9">{{ $first->tanggal }}</dd>
            <dt class="col-md-3">Kode master saat build</dt><dd class="col-md-9">{{ $first->kodeMasterFaskes ?? 'NULL' }}</dd>
            <dt class="col-md-3">Kelompok kanonis</dt><dd class="col-md-9 text-break"><code>{{ $detail['hash'] }}</code></dd>
            <dt class="col-md-3">Pola</dt><dd class="col-md-9">{{ $detail['group']['pattern'] }}</dd>
        </dl>
        @if($detail['blockers'])
            <div class="alert alert-warning mb-0 mt-2">
                <strong>Tidak dapat memilih kandidat.</strong>
                <div>{{ implode(', ', $detail['blockers']) }}</div>
                <div class="small">Periksa mapping, batch, flag lain atau integritas data. Mapping yang berubah memerlukan effective build yang sesuai; jangan mengubah histori build.</div>
            </div>
        @endif
        @if($detail['active'])
            <div class="alert {{ $detail['stale'] ? 'alert-danger' : 'alert-info' }} mb-0 mt-2">
                <strong>{{ $detail['stale'] ? 'Pilihan tidak lagi valid; periksa ulang.' : 'Pilihan manual tercatat (bukan persetujuan laporan).' }}</strong>
                <div>Event #{{ $latest->id }} · Item #{{ $latest->chosen_item_id }} · Permintaan {{ $latest->chosen_request }}</div>
                <div>Reviewer {{ $latest->reviewer_key }} · {{ $latest->created_at }}</div>
            </div>
        @endif
    </div></div>
    <div class="card bq-card mb-3"><div class="card-body">
        <h5>Bandingkan kandidat</h5>
        <div class="table-responsive">
            <table class="table table-bordered bq-table">
                <thead><tr><th>Field</th>
                    @foreach($detail['items'] as $item)
                        <th>
                            @if(isset($detail['issue_ids'][$item->id]) && app('router')->has('newlplpo.bekasi.quality.show'))
                                <a href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $detail['issue_ids'][$item->id]]) }}">Item #{{ $item->id }} · lineage</a>
                            @else
                                Item #{{ $item->id }}
                            @endif
                            @if($detail['active'] && (int) $latest->chosen_item_id === (int) $item->id)
                                <span class="badge bg-primary">Pilihan tercatat</span>
                            @endif
                        </th>
                    @endforeach
                </tr></thead>
                <tbody>
                @foreach($fields as $field => $label)
                    <tr class="{{ $field === 'permintaan' ? 'table-warning' : '' }}">
                        <th>{{ $label }}</th>
                        @foreach($detail['items'] as $item)
                            <td class="text-end">{{ $item->{$field} ?? 'NULL' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr><th>Raw representatif</th>@foreach($detail['items'] as $item)<td>#{{ $item->representative_raw_id }}</td>@endforeach</tr>
                <tr><th>Kemunculan snapshot target</th>@foreach($detail['items'] as $item)<td>{{ $item->occurrence_count }}</td>@endforeach</tr>
                <tr><th>Kemunculan snapshot pembanding</th>@foreach($detail['items'] as $item)<td>{{ $item->compare_occurrence_count }}</td>@endforeach</tr>
                <tr><th>Flag awal</th>@foreach($detail['items'] as $item)<td>{{ implode(', ', json_decode($item->flags, true)) }}</td>@endforeach</tr>
                </tbody>
            </table>
        </div>
        <p class="small text-muted mb-0">Nilai tidak dijumlahkan antar kandidat. NULL berbeda dari nol. Buka lineage untuk memeriksa bukti sumber.</p>
    </div></div>
    @if($canSelect || $canRevoke)
        <div class="card bq-card mb-3"><div class="card-body">
            <h5>{{ $canRevoke ? 'Batalkan pilihan tercatat' : 'Pilih satu kandidat' }}</h5>
            <form method="POST" action="{{ route('newlplpo.bekasi.quality.request-decisions.store', ['run' => $run->id, 'hash' => $detail['hash']]) }}">
                @csrf
                <input type="hidden" name="action" value="{{ $action }}">
                <input type="hidden" name="expected_previous_id" value="{{ $latest->id ?? 0 }}">
                <input type="hidden" name="fingerprint" value="{{ $detail['fingerprint'] }}">
                <input type="hidden" name="request_token" value="{{ $requestToken }}">
                @if($canSelect)
                    <fieldset class="mb-3">
                        <legend class="fs-6">Kandidat yang sesuai bukti</legend>
                        @foreach($detail['group']['requests'] as $c)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" required name="candidate_id" id="rd-item-{{ $c['id'] }}" value="{{ $c['id'] }}" @checked(old('candidate_id') !== null && (string) old('candidate_id') === (string) $c['id'])>
                                <label class="form-check-label" for="rd-item-{{ $c['id'] }}">Item #{{ $c['id'] }} · Permintaan {{ $c['value'] ?? 'NULL' }}</label>
                            </div>
                        @endforeach
                    </fieldset>
                @endif
                <div class="mb-3">
                    <label class="form-label" for="rd-ref">Referensi bukti (nomor dokumen, tanggal konfirmasi, atau tiket)</label>
                    <input class="form-control" name="evidence_ref" id="rd-ref" required minlength="3" maxlength="255" value="{{ old('evidence_ref') }}">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="rd-reason">Alasan {{ $canRevoke ? 'pembatalan' : 'pemilihan' }} (minimal 10 karakter)</label>
                    <textarea class="form-control" name="reason" id="rd-reason" required minlength="10" maxlength="2000" rows="3">{{ old('reason') }}</textarea>
                </div>
                <div class="form-check mb-3">
                    <input type="checkbox" name="confirmed" value="1" id="rd-confirm" class="form-check-input" required>
                    <label class="form-check-label" for="rd-confirm">
                        {{ $canRevoke ? 'Saya mengonfirmasi pembatalan pilihan ini. Histori keputusan tetap tersimpan.' : 'Saya telah memeriksa bukti sumber, memastikan kedua kandidat mewakili transaksi stok yang sama, dan memilih nilai permintaan yang benar. Ini bukan persetujuan rekap final.' }}
                    </label>
                </div>
                <button class="btn {{ $canRevoke ? 'btn-outline-danger' : 'btn-primary' }}" type="submit">{{ $canRevoke ? 'Catat pembatalan' : 'Simpan keputusan pilihan' }}</button>
            </form>
        </div></div>
    @endif
    <div class="card bq-card"><div class="card-body">
        <h5>Histori keputusan</h5>
        <div class="table-responsive">
            <table class="table table-hover bq-table align-middle">
                <thead><tr><th>Event / sebelumnya</th><th>Aksi / kandidat</th><th>Reviewer / waktu</th><th>Referensi dan alasan</th></tr></thead>
                <tbody>
                @forelse($history as $event)
                    <tr>
                        <td>#{{ $event->id }}<div class="small text-muted">Sebelumnya: {{ $event->previous_decision_id ?? '-' }}</div></td>
                        <td>{{ $event->action }}
                            @if($event->chosen_item_id !== null)
                                <div class="small">Item #{{ $event->chosen_item_id }} · {{ $event->chosen_request }}</div>
                            @endif
                        </td>
                        <td>{{ $event->reviewer_key }}<div class="small text-muted">{{ $event->created_at }}</div></td>
                        <td class="text-break"><strong>{{ $event->evidence_ref }}</strong><div>{{ $event->reason }}</div></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted text-center">Belum ada keputusan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('newlplpo.bekasi.quality.pagination', ['paginator' => $history])
    </div></div>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3b2">
@endpush
