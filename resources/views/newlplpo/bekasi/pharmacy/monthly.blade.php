@extends('newlplpo.layouts.master')
@section('title','Rekap Bulanan LPLPO Bekasi')
@section('content')
<div class="container-fluid py-3 bph-page">
    <div class="d-flex justify-content-between flex-wrap align-items-start gap-2 mb-3">
        <div>
            <div class="bph-eyebrow">FARMASI · KOTA BEKASI</div>
            <h3 class="bph-heading">Rekap Bulanan LPLPO</h3>
            <div class="text-muted">Laporan pemakaian dan lembar permintaan obat · {{ $access['label'] }}</div>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('newlplpo.bekasi.dashboard.index', ['month'=>$month,'faskes'=>$access['selected']]) }}">Dashboard farmasi</a>
    </div>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if($months !== [])
        @include('newlplpo.bekasi.pharmacy.filter',['isMonthly'=>true])
    @endif
    @if(!$run)
        <div class="alert alert-info">Belum ada data LPLPO yang dapat ditampilkan untuk periode tersebut.</div>
    @else
        <div class="card bph-panel">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div><h5 class="mb-1">Laporan Pemakaian dan Lembar Permintaan Obat</h5><div class="text-muted small">{{ \Carbon\Carbon::parse($month.'-01')->locale('id')->translatedFormat('F Y') }} · {{ $access['label'] }} · {{ $rows->total() }} baris · {{ $previewCount }} dapat dihitung</div>
                        <div class="text-muted small">Cakupan data: {{ \Carbon\Carbon::parse($period['from'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($period['to'])->format('d/m/Y') }} @if($period['partial']) (bulan parsial) @endif</div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('newlplpo.bekasi.dashboard.monthly.excel',$monthlyParams) }}" class="btn btn-success">Export Excel</a>
                        <a href="{{ route('newlplpo.bekasi.dashboard.monthly.export',$monthlyParams) }}" class="btn btn-outline-success">Export CSV</a>
                        @if($access['selected'] !== '')
                            <a href="{{ route('newlplpo.bekasi.dashboard.monthly.print',$monthlyParams) }}" class="btn btn-outline-primary" target="_blank" rel="noopener">Format cetak LPLPO</a>
                        @else
                            <span class="small text-muted align-self-center">Pilih Puskesmas untuk mencetak satu laporan.</span>
                        @endif
                    </div>
                </div>
                <form method="GET" action="{{ route('newlplpo.bekasi.dashboard.monthly') }}" class="row g-2 align-items-end mb-3">
                    @foreach($scopeParams as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                    <div class="col-md-3"><label for="ph-search" class="form-label">Cari obat / KFA / faskes</label><input class="form-control" type="search" id="ph-search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150"></div>
                    <div class="col-md-2"><label for="ph-unit" class="form-label">Satuan</label><select class="form-select" id="ph-unit" name="unit"><option value="">Semua satuan</option>
                        @foreach($units as $entry)<option value="{{ $entry }}" @selected(($filters['unit'] ?? '') === $entry)>{{ $entry }}</option>@endforeach
                    </select></div>
                    <div class="col-md-2"><label for="ph-status" class="form-label">Kualitas</label><select class="form-select" id="ph-status" name="status">
                        <option value="">Semua</option><option value="PREVIEW" @selected(($filters['status'] ?? '') === 'PREVIEW')>Dapat dihitung</option><option value="REVIEW" @selected(($filters['status'] ?? '') === 'REVIEW')>Perlu verifikasi</option>
                    </select></div>
                    <div class="col-md-3">
                        <label for="ph-stock-source" class="form-label">Sumber persediaan</label>
                        <select class="form-select" id="ph-stock-source" name="source">
                            @foreach(['ALL'=>'Semua sumber', 'RUTIN'=>'Rutin', 'PROGRAM'=>'Program', 'JKN'=>'JKN'] as $code=>$label)
                                <option value="{{ $code }}" @selected($source === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto"><button type="submit" class="btn btn-primary">Terapkan</button></div>
                </form>
                <p class="small text-muted mb-2">Permintaan dan stok optimum mencakup seluruh sumber. Ekspor dan cetak mengikuti filter aktif, bukan hanya halaman saat ini.</p>
                @include('newlplpo.bekasi.pharmacy.lplpo-table',['startNumber'=>$rows->firstItem() ?? 1, 'simpleQualityLabels'=>true])
                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 gap-2">
                    <span class="small text-muted">Halaman {{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
                    <div class="d-flex gap-2">
                        @if($rows->previousPageUrl())<a class="btn btn-outline-secondary btn-sm" href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif
                        @if($rows->nextPageUrl())<a class="btn btn-outline-secondary btn-sm" href="{{ $rows->nextPageUrl() }}">Selanjutnya</a>@endif
                    </div>
                </div>
                <p class="small text-muted mt-3 mb-0">
                    *Persediaan = stok awal + penerimaan. Sisa stok terhitung = persediaan − pemakaian; API tidak memberikan semua penyesuaian atau kuantitas kedaluwarsa.
                    ED adalah tanggal kedaluwarsa, bukan jumlah obat rusak. Tanda — berarti nilai belum tersedia atau belum dapat dihitung, bukan nol. Data per bulan dari tanggal LPLPO, bukan konfirmasi bulan pelayanan. Tidak ada penjumlahan lintas satuan.
                </p>
            </div>
        </div>
    @endif
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-pharmacy.css') }}?v=1.0.3.2">
@endpush

@push('script')
<script src="{{ asset('js/newlplpo/bekasi-pharmacy.js') }}?v=1.0.3.2" defer></script>
@endpush
