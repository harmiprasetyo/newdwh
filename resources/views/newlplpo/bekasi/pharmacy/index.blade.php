@extends('newlplpo.layouts.master')
@section('title','Dashboard Farmasi Kota Bekasi')
@section('content')
<div class="container-fluid py-3 bph-page">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <div class="bph-eyebrow">FARMASI · KOTA BEKASI</div>
            <h3 class="bph-heading">Dashboard LPLPO</h3>
            <div class="text-muted">{{ $access['label'] }} · Monitoring pemakaian, penerimaan, persediaan dan permintaan</div>
            @if($run)
                <div class="text-muted small">
                    Cakupan data: {{ \Carbon\Carbon::parse($period['from'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($period['to'])->format('d/m/Y') }}
                    @if($period['partial']) (bulan parsial) @endif
                </div>
            @endif
        </div>
        <a href="{{ route('newlplpo.bekasi.dashboard.monthly', ['month'=>$month,'faskes'=>$access['selected']]) }}" class="btn btn-primary">Rekap bulanan LPLPO</a>
    </div>
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if($months !== [])
        @include('newlplpo.bekasi.pharmacy.filter')
    @endif
    @if(!$run)
        <div class="alert alert-info">Belum ada data LPLPO yang dapat ditampilkan untuk periode tersebut.</div>
    @else
        <div class="card bph-filter mb-3">
            <div class="card-body">
                <form action="{{ route('newlplpo.bekasi.dashboard.index') }}" method="GET" class="row g-3 align-items-end">
                    @foreach($scopeParams as $key=>$value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <div class="col-sm-6 col-lg-3">
                        <label for="chart-unit" class="form-label">Satuan untuk chart</label>
                        <select name="unit" id="chart-unit" class="form-select" @disabled($units->isEmpty())>
                            @foreach($units as $entry)<option value="{{ $entry }}" @selected($unit === $entry)>{{ $entry }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="chart-source" class="form-label">Sumber persediaan</label>
                        <select name="source" id="chart-source" class="form-select">
                            @foreach(['ALL'=>'Semua sumber','RUTIN'=>'Rutin','PROGRAM'=>'Program','JKN'=>'JKN'] as $key=>$label)
                                <option value="{{ $key }}" @selected($source === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Perbarui chart</button></div>
                    <div class="col text-muted small">Perbandingan kuantitas hanya dalam satu satuan. Permintaan dan stok optimum tidak dibagi menurut sumber oleh SIPO.</div>
                </form>
            </div>
        </div>
        @php
            $fmt = fn($v) => \App\Services\NewLplpo\BekasiQuantityMath::format($v);
            $a = $analysis;
        @endphp
        <div class="row g-3 mb-3">
            @foreach([
                ['Pemakaian','used','bph-blue','Kuantitas terlapor'],
                ['Penerimaan','received','bph-green','Kuantitas terlapor'],
                ['Sisa stok terhitung','closing','bph-navy','Saldo aritmetika'],
                ['Permintaan','requested','bph-amber','Seluruh sumber'],
            ] as [$label,$field,$color,$caption])
                <div class="col-6 col-xl-3">
                    <section class="card bph-kpi {{ $color }}">
                        <div class="bph-kpi-label">{{ $label }}</div>
                        <div class="bph-kpi-value">{{ $fmt($a['totals'][$field]) }} <small>{{ $unit ?? '—' }}</small></div>
                        <div class="bph-subtle">{{ $a['counts'][$field] }}/{{ $a['rows_count'] }} baris · {{ $caption }}</div>
                    </section>
                </div>
            @endforeach
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-4"><div class="card bph-mini"><span>Jenis obat/BMHP dengan pemakaian positif</span><strong>{{ $a['positive_usage_drugs'] }}</strong></div></div>
            <div class="col-md-4"><div class="card bph-mini"><span>Baris Puskesmas–obat bersisa nol</span><strong>{{ $a['zero'] }}</strong></div></div>
            <div class="col-md-4"><div class="card bph-mini"><span>Baris Puskesmas–obat bersisa negatif</span><strong>{{ $a['negative'] }}</strong></div></div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-xl-7">
                @include('newlplpo.bekasi.pharmacy.ranking', ['heading'=>'10 Besar Pemakaian Obat / BMHP','subtitle'=>'Total pemakaian dari data yang dapat dihitung','metric'=>'used','ranking'=>$a['top']['used'],'tone'=>'bph-bar-blue'])
            </div>
            <div class="col-xl-5">
                @include('newlplpo.bekasi.pharmacy.ranking', ['heading'=>'10 Besar Permintaan','subtitle'=>'Permintaan obat dari seluruh sumber','metric'=>'requested','ranking'=>$a['top']['requested'],'tone'=>'bph-bar-amber'])
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-xl-7">
                @include('newlplpo.bekasi.pharmacy.ranking', ['heading'=>'10 Besar Penerimaan','subtitle'=>'Penerimaan dari sumber terpilih','metric'=>'received','ranking'=>$a['top']['received'],'tone'=>'bph-bar-green'])
            </div>
            <div class="col-xl-5">
                <div class="card bph-panel h-100"><div class="card-body">
                    <h5 class="bph-panel-title">Pemakaian menurut sumber</h5>
                    <p class="bph-subtle">Perbandingan Rutin, Program, JKN pada baris yang memiliki ketiga nilai lengkap · {{ $unit ?? '—' }}.</p>
                    @php $maxSource = max(array_merge([1.0], array_values(array_map(fn($v) => (float) ($v ?? 0), $a['by_source'])))); @endphp
                    @foreach($a['by_source'] as $key=>$value)
                        <div class="bph-source-row">
                            <div class="d-flex justify-content-between"><strong>{{ $key }}</strong><strong>{{ $fmt($value) }}</strong></div>
                            <div class="bph-track"><div class="bph-bar {{ $key === 'RUTIN' ? 'bph-bar-blue' : ($key === 'PROGRAM' ? 'bph-bar-green' : 'bph-bar-amber') }}" data-width="{{ $value === null ? 0 : min(100,max(0,100*(float)$value/$maxSource)) }}"></div></div>
                        </div>
                    @endforeach
                    <hr>
                    <h6>Ketersediaan data kuantitas</h6>
                    <div>{{ $a['preview_count'] }} dari {{ $a['rows_count'] }} baris Puskesmas–obat dapat dihitung.</div>
                    <progress class="bph-progress" value="{{ $a['preview_count'] }}" max="{{ max(1,$a['rows_count']) }}"></progress>
                    <div class="bph-subtle">Data yang belum tersedia atau belum dapat dihitung bukan berarti stok nol.</div>
                </div></div>
            </div>
        </div>
        <div class="mb-3">
            @include('newlplpo.bekasi.pharmacy.ranking', ['heading'=>'10 Besar Sisa Persediaan Terhitung','subtitle'=>'Sisa stok positif dari data yang dapat dihitung','metric'=>'closing','ranking'=>$a['top']['closing'],'tone'=>'bph-bar-blue'])
        </div>
        <div class="card bph-panel mb-3"><div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div><h5 class="bph-panel-title mb-1">Perhatian persediaan</h5><div class="bph-subtle">Maksimal 20 baris dengan sisa terhitung nol atau negatif. Bukan status stok resmi.</div></div>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('newlplpo.bekasi.dashboard.monthly', $params) }}">Lihat rekap LPLPO</a>
            </div>
            <div class="table-responsive"><table class="table table-sm align-middle bph-table mb-0">
                <thead><tr><th>Puskesmas</th><th>Obat / BMHP</th><th>Satuan</th><th class="text-end">Pemakaian</th><th class="text-end">Sisa terhitung</th></tr></thead>
                <tbody>
                    @forelse($a['stock_watch'] as $row)
                        <tr><td>{{ $row['nama_pkm'] }}</td><td>{{ $row['nama_obat'] }}</td><td>{{ $row['satuan'] }}</td><td class="text-end">{{ $fmt($row['values'][$source]['used']) }}</td><td class="text-end text-danger fw-bold">{{ $fmt($row['values'][$source]['closing']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">Tidak ditemukan baris bernilai nol/negatif dari data yang dapat dihitung.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div></div>
    @endif
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-pharmacy.css') }}?v=1.0.3.2">
@endpush
@push('script')
<script src="{{ asset('js/newlplpo/bekasi-pharmacy.js') }}?v=1.0.3.2" defer></script>
@endpush
