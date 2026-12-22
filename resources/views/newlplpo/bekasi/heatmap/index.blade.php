@extends('newlplpo.layouts.master')
@section('title', 'Heatmap Obat Esensial Bekasi')

@section('content')
@php
    $math = \App\Services\NewLplpo\BekasiQuantityMath::class;
    $rules = \App\Services\NewLplpo\BekasiEssentialHeatmapRules::class;
    $heatmap = \App\Services\NewLplpo\BekasiEssentialHeatmapService::class;
    $legend = [
        ['RED', 'Kurang dari 25%'],
        ['ORANGE', '25% – kurang dari 35%'],
        ['YELLOW', '35% – 50%'],
        ['GREEN', 'Lebih dari 50%'],
        ['NO_DATA', 'Data tidak tersedia'],
    ];
@endphp
<div class="container-fluid py-3 beh-page">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h3 class="beh-title">Heatmap Obat Esensial</h3>
            <div class="text-muted">Kota Bekasi{{ $timeline ? ' · ' . $access['label'] : ' · Perbandingan Puskesmas' }}</div>
        </div>
        @if(\App\Http\Middleware\BekasiEssentialDinkesOnly::allows(auth()->user())
            && app('router')->has('newlplpo.bekasi.stok-esensial.index'))
            <a class="btn btn-outline-secondary beh-controls" href="{{ route('newlplpo.bekasi.stok-esensial.index') }}">
                Pengaturan Obat Esensial
            </a>
        @endif
    </div>

    @if($errors->any())
        <div class="alert alert-danger beh-controls" role="alert">{{ $errors->first() }}</div>
    @endif

    @if(!$masterReady)
        <div class="card beh-card"><div class="card-body">Master obat esensial Kota Bekasi belum tersedia. Hubungi administrator untuk menyelesaikan instalasi modul v1.0.5.0.</div></div>
    @elseif(!$hasCatalog)
        <div class="card beh-card"><div class="card-body">Belum tersedia data rekap LPLPO Bekasi yang dapat ditampilkan.</div></div>
    @else
        <div class="card beh-card mb-3 beh-controls">
            <div class="card-body">
                <form method="GET" action="{{ route('newlplpo.bekasi.heatmap.index') }}" class="row g-2 align-items-end">
                    <input type="hidden" name="province" value="32">
                    <input type="hidden" name="city" value="3275">
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label" for="beh-province">Provinsi</label>
                        <input id="beh-province" class="form-control" value="Jawa Barat" readonly>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label" for="beh-city">Kabupaten/Kota</label>
                        <input id="beh-city" class="form-control" value="Kota Bekasi" readonly>
                    </div>
                    @if($timeline)
                        <div class="col-lg-3 col-md-4">
                            <label for="beh-faskes-label" class="form-label">Puskesmas</label>
                            <input id="beh-faskes-label" class="form-control" value="{{ $access['label'] }}" readonly>
                            <input type="hidden" name="faskes" value="{{ $access['selected'] }}">
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label for="beh-from" class="form-label">Bulan mulai</label>
                            <select id="beh-from" name="from_month" class="form-select">
                                @if(!isset($periods['available'][$periods['from']]))
                                    <option value="{{ $periods['from'] }}" selected>{{ $heatmap::monthLabel($periods['from']) }} (belum tersedia)</option>
                                @endif
                                @foreach($periods['available'] as $key => $p)
                                    <option value="{{ $key }}" @selected($periods['from'] === $key)>{{ $heatmap::monthLabel($key) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label for="beh-to" class="form-label">Bulan akhir</label>
                            <select id="beh-to" name="to_month" class="form-select">
                                @if(!isset($periods['available'][$periods['to']]))
                                    <option value="{{ $periods['to'] }}" selected>{{ $heatmap::monthLabel($periods['to']) }} (belum tersedia)</option>
                                @endif
                                @foreach($periods['available'] as $key => $p)
                                    <option value="{{ $key }}" @selected($periods['to'] === $key)>{{ $heatmap::monthLabel($key) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <div class="col-lg-2 col-md-4">
                            <label for="beh-month" class="form-label">Bulan laporan</label>
                            <select id="beh-month" name="month" class="form-select">
                                @if(!isset($periods['available'][$periods['from']]))
                                    <option value="{{ $periods['from'] }}" selected>{{ $heatmap::monthLabel($periods['from']) }} (belum tersedia)</option>
                                @endif
                                @foreach($periods['available'] as $key => $p)
                                    <option value="{{ $key }}" @selected($periods['from'] === $key)>{{ $heatmap::monthLabel($key) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label for="beh-faskes" class="form-label">Puskesmas</label>
                            <select id="beh-faskes" name="faskes" class="form-select">
                                <option value="">Seluruh Puskesmas Kota Bekasi</option>
                                @foreach($access['masters'] as $master)
                                    <option value="{{ $master->kodeFaskes }}" @selected($access['selected'] === (string)$master->kodeFaskes)>
                                        {{ $master->namaFaskes }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-lg-3 col-md-6">
                        <label for="beh-q" class="form-label">Cari obat / KFA / satuan</label>
                        <input type="search" name="q" id="beh-q" class="form-control" maxlength="150" value="{{ $search }}" placeholder="Nama obat, kode KFA">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Tampilkan</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card beh-card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1">Ketersediaan Stok Obat Esensial</h5>
                        <div class="small text-muted">
                            @if($timeline)
                                {{ $heatmap::monthLabel($periods['from']) }} – {{ $heatmap::monthLabel($periods['to']) }} ·
                                {{ $periods['covered_count'] }} bulan memiliki cakupan data
                                @if($periods['missing_count']) · {{ $periods['missing_count'] }} bulan belum tersedia @endif
                            @elseif($periods['covered_count'])
                                Data {{ $periods['date_from'] }} s/d {{ $periods['date_to'] }}
                            @else
                                Belum ada data untuk bulan terpilih
                            @endif
                            · {{ number_format($totalDrugs, 0, ',', '.') }} jenis obat ·
                            {{ count($columns) }} {{ $timeline ? 'bulan' : 'Puskesmas' }}
                        </div>
                    </div>
                    <div class="d-flex gap-2 beh-controls align-items-center">
                        @if($columns !== [] && $totalDrugs > 0)
                            <a class="btn btn-outline-success btn-sm" href="{{ route('newlplpo.bekasi.heatmap.export', $params) }}">Export CSV</a>
                            @if(count($columns) <= 12)
                                <button type="button" id="beh-print" class="btn btn-outline-secondary btn-sm">Cetak halaman</button>
                            @endif
                        @endif
                    </div>
                </div>
                <div class="beh-legend mt-3" aria-label="Legenda warna">
                    @foreach($legend as [$key, $label])
                        <span><i class="beh-cell beh-{{ strtolower($key) }}"></i>{{ $label }}</span>
                    @endforeach
                </div>
                <div class="small text-muted mt-2">
                    Persentase = (sisa stok terhitung − stok minimal kota) / stok minimal kota × 100%.
                    Abu-abu mencakup data yang tidak tersedia, belum valid, batas minimal tidak valid, atau bukan esensial pada tahun tersebut.
                </div>
                <div class="small text-muted mt-1">
                    Sisa dihitung dari seluruh sumber Rutin, Program, dan JKN pada rekap yang dapat ditampilkan; bukan saldo akhir bulan yang disahkan.
                    @if(collect($periods['selected'])->contains(fn($p) => $p['partial']))
                        Sebagian atau seluruh cakupan bulan bersifat parsial.
                    @endif
                </div>

                @if($totalDrugs === 0)
                    <div class="text-center text-muted py-5">Belum ada obat esensial yang sesuai dengan tahun dan pencarian.</div>
                @elseif($columns === [])
                    <div class="text-center text-muted py-5">Master Puskesmas Kota Bekasi tidak tersedia untuk filter tersebut.</div>
                @else
                    <div class="beh-summary mt-3" aria-label="Ringkasan sel halaman ini">
                        <span class="text-muted">Sel pada halaman ini:</span>
                        @foreach(['RED', 'ORANGE', 'YELLOW', 'GREEN'] as $color)
                            <span class="beh-count beh-{{ strtolower($color) }}">{{ number_format($counts[$color], 0, ',', '.') }} {{ $rules::LABELS[$color] }}</span>
                        @endforeach
                        <span class="beh-count beh-no_data">{{ number_format($counts['NO_DATA'] + $counts['REVIEW'] + $counts['NO_THRESHOLD'] + $counts['NOT_ESSENTIAL'], 0, ',', '.') }} Abu-abu</span>
                    </div>
                    <div class="beh-scroll mt-3" tabindex="0" aria-label="Tabel heatmap dapat digeser">
                        <table class="table beh-table mb-0">
                            <thead>
                                <tr>
                                    <th scope="col" class="beh-drug">Obat / BMHP</th>
                                    @foreach($columns as $column)
                                        <th scope="col" class="beh-column" title="{{ $timeline ? $column['month'] : $column['master'] }}">
                                            {{ $column['label'] }}
                                            @if(!$column['available'])
                                                <small class="d-block">Belum tersedia</small>
                                            @elseif($timeline && $column['partial'])
                                                <small class="d-block">Parsial</small>
                                                <small class="d-block">{{ $periods['selected'][$column['month']]['from'] }} – {{ $periods['selected'][$column['month']]['to'] }}</small>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $drug)
                                    <tr>
                                        <th scope="row" class="beh-drug">
                                            <div class="beh-drug-name">{{ $drug['name'] }}</div>
                                            <small class="text-muted">{{ $drug['unit'] }} · {{ $drug['kfa'] ?? 'Tanpa KFA' }}</small>
                                            @foreach($drug['settings'] as $year => $setting)
                                                <small class="beh-threshold d-block">{{ $year }} · Min. {{ $math::format($setting['minimum']) }} · Opt. {{ $math::format($setting['optimum']) }}</small>
                                            @endforeach
                                        </th>
                                        @foreach($drug['cells'] as $cell)
                                            @php
                                                $column = $columns[$loop->index];
                                                $tooltip = $column['label'] . ' · ' . $drug['name'] . ' · ' . $rules::LABELS[$cell['status']]
                                                    . ' · Minimal: ' . $math::format($cell['minimum'])
                                                    . ' · Optimum: ' . $math::format($cell['optimum'])
                                                    . ($cell['reason'] ? ' · ' . $cell['reason'] : '');
                                            @endphp
                                            <td class="beh-cell beh-{{ strtolower($cell['status']) }}" title="{{ $tooltip }}">
                                                <div class="beh-value">{{ $math::format($cell['closing']) }}</div>
                                                <div class="beh-percent">{{ $rules::formatPercentage($cell['percentage']) }}</div>
                                                @if($cell['percentage'] === null)
                                                    <small class="beh-state">{{ $rules::LABELS[$cell['status']] }}</small>
                                                @else
                                                    <span class="visually-hidden">{{ $rules::LABELS[$cell['status']] }}</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 beh-controls">
                        <small class="text-muted">{{ $rows->firstItem() }}–{{ $rows->lastItem() }} dari {{ $rows->total() }} obat</small>
                        @if($rows->hasPages())
                            <div>{{ $rows->links('pagination::bootstrap-5') }}</div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-heatmap-esensial.css') }}?v=1.0.6.0">
@endpush
@push('script')
<script src="{{ asset('js/newlplpo/bekasi-heatmap-esensial.js') }}?v=1.0.6.0" defer></script>
@endpush
