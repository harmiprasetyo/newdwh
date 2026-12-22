@extends('newlplpo.layouts.master')
@section('title', 'Import Monitoring SIPO Bekasi')
@section('content')
<div id="bekasi-monitor" class="container-fluid py-3" data-csrf="{{ csrf_token() }}" data-options="{{ route('newlplpo.bekasi.monitoring.master-options') }}" data-save="{{ route('newlplpo.bekasi.monitoring.mapping', ['id'=>0]) }}" data-summary="{{ route('newlplpo.bekasi.monitoring.summary') }}" data-states="{{ route('newlplpo.bekasi.monitoring.states') }}" data-logs="{{ route('newlplpo.bekasi.monitoring.logs') }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div><h4>Import Monitoring SIPO Bekasi</h4><div class="text-muted small">Database lokal · Monitoring & mapping manual · Refresh 30 detik</div></div>
        <button id="bm-refresh" class="btn btn-primary" type="button">Refresh</button>
    </div>
    <div id="bm-error" class="alert alert-danger d-none" role="alert"></div>
    <div id="bm-time" class="small text-muted mb-3" aria-live="polite">Memuat data...</div>
    <div id="bm-counts" class="row g-3 mb-3"></div>
    <div class="row g-3 mb-3">
        <div class="col-lg-6"><div class="card h-100 shadow-sm"><div class="card-body"><h5>Status Sinkronisasi</h5><div id="bm-state"></div><hr><h6>Konfigurasi</h6><div id="bm-config"></div></div></div></div>
        <div class="col-lg-6"><div class="card h-100 shadow-sm"><div class="card-body"><h5>Master Faskes Mapping</h5><div id="bm-mapping"></div><div class="progress my-3"><div id="bm-bar" class="progress-bar bg-success" role="progressbar" aria-label="Mapping coverage"></div></div><div id="bm-review" class="table-responsive"></div><h6 class="mt-3">Mapping manual tersimpan</h6><div id="bm-manual" class="table-responsive"></div>
        <form id="bm-map-form" class="border rounded p-3 mt-3 d-none"><h6>Mapping Manual Faskes</h6><p id="bm-map-name"></p><label for="bm-map-select">Pilih Puskesmas</label><select id="bm-map-select" class="form-select mb-2" required></select><div id="bm-map-error" class="text-danger small" role="alert"></div><button type="submit" class="btn btn-primary btn-sm">Simpan Mapping</button> <button type="button" id="bm-map-cancel" class="btn btn-outline-secondary btn-sm">Batal</button></form></div></div></div>
        <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body"><h5>Integritas Data</h5><div id="bm-integrity"></div></div></div></div>
        <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body"><h5>Statistik Import Historis</h5><div id="bm-stats"></div><small class="text-muted">Jumlah percobaan halaman, termasuk pengulangan. Bukan jumlah record unik atau durasi batch.</small></div></div></div>
    </div>
    <div class="card shadow-sm mb-3"><div class="card-body"><h5>Riwayat Sinkronisasi</h5><div id="bm-states" class="table-responsive"></div><div id="bm-states-nav" class="d-flex gap-2 align-items-center"></div></div></div>
    <div class="card shadow-sm"><div class="card-body"><h5>Aktivitas Import</h5>
        <form id="bm-filter" class="row g-2 align-items-end mb-3">
            <div class="col-md-3"><label class="form-label" for="bm-scope">Scope</label><input id="bm-scope" name="scope" class="form-control" placeholder="YYYY-MM-DD:YYYY-MM-DD" maxlength="21"></div>
            <div class="col-md-2"><label class="form-label" for="bm-status">Status</label><select id="bm-status" name="status" class="form-select"><option value="">Semua</option><option value="success">Success</option><option value="failed">Failed</option></select></div>
            <div class="col-md-3"><label class="form-label" for="bm-from">Tanggal mulai log</label><input id="bm-from" name="from" type="date" class="form-control"></div>
            <div class="col-md-3"><label class="form-label" for="bm-to">Tanggal akhir log</label><input id="bm-to" name="to" type="date" class="form-control"></div>
            <div class="col-md-1"><button class="btn btn-primary" type="submit">Filter</button></div>
        </form><div id="bm-logs" class="table-responsive"></div><div id="bm-logs-nav" class="d-flex gap-2 align-items-center"></div>
    </div></div>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-import-monitoring.css') }}?v=1011">
@endpush
@push('script')
<script src="{{ asset('js/newlplpo/bekasi-import-monitoring.js') }}?v=1011" defer></script>
@endpush
