@extends('newlplpo.layouts.master')
@section('title', 'Dashboard LPLPO Kota Bekasi')
@section('content')
<div class="container-fluid py-3 brd-page">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Dashboard LPLPO Kota Bekasi</h4>
            <div class="text-muted">Cakupan laporan dan preview kuantitas per periode dan puskesmas.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($data)
                <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.structure-audit.index', ['tab'=>'effective', 'effective'=>$data['run']->id]) }}">Audit struktur</a>
            @endif
            @if(app('router')->has('newlplpo.bekasi.quality.index'))
                <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.index', $data ? ['run' => $data['run']->id] : []) }}">Review kualitas data</a>
            @endif
        </div>
    </div>
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @if(!$data)
        <div class="alert alert-info">Belum ada effective run. Buat effective run dari snapshot yang lengkap untuk mengakses dashboard.</div>
    @else
        @php
            $run = $data['run'];
            $s = $data['summary'];
            $baseFilters = [
                'run' => $run->id, 'from' => $filters['from'], 'to' => $filters['to'],
                'province' => $filters['province'], 'city' => $filters['city'],
                'faskes' => $filters['faskes'] ?? '', 'source' => $filters['source'],
            ];
            $selectedReport = $filters['tab'] === 'items' && !empty($filters['report'])
                ? collect($data['reports'])->firstWhere('key', $filters['report']) : null;
            $maxReports = max(1, ...array_column($data['months'], 'reports'));
        @endphp
        <div class="brd-banner mb-3">
            <div class="brd-status mb-1">
                <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
                <strong>Rekap sementara — bukan laporan stok final</strong>
                <span>Run #{{ $run->id }} · Snapshot #{{ $run->snapshot_run_id }} vs #{{ $run->compare_run_id }}</span>
            </div>
            <div class="small">Cakupan mencakup seluruh kandidat pada scope terpilih. Kuantitas hanya ditampilkan untuk kandidat tanpa blocker, mapping valid, satu varian/ED dalam kelompok obat per laporan dan keanggotaan snapshot stabil. Data lainnya ditahan, bukan dianggap nol.</div>
            @if(!$data['stable'])
                <div class="small fw-bold mt-1">Keanggotaan snapshot belum stabil; seluruh kuantitas ditahan.</div>
            @endif
        </div>

        <div class="brd-card p-3 mb-3">
            <form method="GET" action="{{ route('newlplpo.bekasi.dashboard.technical') }}" class="row g-2 align-items-end mb-3">
                <div class="col-md-7 col-xl-5">
                    <label class="form-label" for="brd-run">Sumber effective run</label>
                    <select class="form-select" name="run" id="brd-run">
                        @foreach($runs as $entry)
                            <option value="{{ $entry->id }}" @selected($entry->id == $run->id)>#{{ $entry->id }} · {{ $entry->scope }} · {{ $entry->reporting_status }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto"><button type="submit" class="btn btn-outline-primary">Pilih run</button></div>
                <div class="col text-muted small align-self-end">Scope tersedia: {{ $data['snapshot']->start_date }} s/d {{ $data['snapshot']->end_date }}.</div>
            </form>
            <form method="GET" action="{{ route('newlplpo.bekasi.dashboard.technical') }}" class="row g-3 align-items-end">
                <input type="hidden" name="run" value="{{ $run->id }}">
                <input type="hidden" name="source" value="{{ $filters['source'] }}">
                <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                <div class="col-sm-6 col-xl-2">
                    <label for="brd-from" class="form-label">Periode mulai</label>
                    <input type="date" name="from" id="brd-from" class="form-control" required
                        min="{{ $data['snapshot']->start_date }}" max="{{ $data['snapshot']->end_date }}" value="{{ $filters['from'] }}">
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label for="brd-to" class="form-label">Periode sampai</label>
                    <input type="date" name="to" id="brd-to" class="form-control" required
                        min="{{ $data['snapshot']->start_date }}" max="{{ $data['snapshot']->end_date }}" value="{{ $filters['to'] }}">
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label for="brd-prov" class="form-label">Provinsi</label>
                    <select class="form-select" name="province" id="brd-prov"><option value="32">Jawa Barat (32)</option></select>
                </div>
                <div class="col-sm-6 col-xl-2">
                    <label for="brd-city" class="form-label">Kabupaten/kota</label>
                    <select class="form-select" name="city" id="brd-city"><option value="3275">Kota Bekasi (3275)</option></select>
                </div>
                <div class="col-sm-8 col-xl-2">
                    <label for="brd-faskes" class="form-label">Puskesmas</label>
                    <select class="form-select" name="faskes" id="brd-faskes">
                        <option value="">Semua puskesmas + sumber review</option>
                        <option value="__MAPPING_REVIEW__" @selected(($filters['faskes'] ?? '') === '__MAPPING_REVIEW__')>Mapping perlu review</option>
                        @foreach($data['masters'] as $master)
                            <option value="{{ $master->kodeFaskes }}" @selected(($filters['faskes'] ?? '') === (string) $master->kodeFaskes)>{{ $master->namaFaskes }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-xl-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                    <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.dashboard.technical', ['run' => $run->id]) }}">Reset</a>
                </div>
                <div class="col-12 brd-muted">Wilayah dikunci khusus Kota Bekasi; filter tanggal berdasarkan tanggal LPLPO di payload, bukan tanggal impor.</div>
            </form>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                <div class="brd-kpi-label">Identitas laporan efektif</div>
                <div class="brd-kpi-number">{{ number_format($s['reports'],0,',','.') }}</div>
                <div class="brd-muted">Dalam periode terpilih</div>
            </div></div>
            <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                <div class="brd-kpi-label">Puskesmas mapped dengan data</div>
                <div class="brd-kpi-number">{{ $s['mapped_faskes'] }} <span class="fs-6 text-muted">{{ $s['master_total'] === null ? '' : '/ '.$s['master_total'] }}</span></div>
                <div class="brd-muted">Master saat ini</div>
            </div></div>
            <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                <div class="brd-kpi-label">Obat/BMHP unik</div>
                <div class="brd-kpi-number">{{ number_format($s['drug_count'],0,',','.') }}</div>
                <div class="brd-muted">Identitas obat/satuan</div>
            </div></div>
            <div class="col-6 col-lg"><div class="brd-card brd-kpi">
                <div class="brd-kpi-label">Total kandidat</div>
                <div class="brd-kpi-number">{{ number_format($s['candidates'],0,',','.') }}</div>
                <div class="brd-muted">Tidak dijumlahkan sebagai stok</div>
            </div></div>
            <div class="col-6 col-lg"><div class="brd-card brd-kpi brd-kpi-preview">
                <div class="brd-kpi-label">Item preview</div>
                <div class="brd-kpi-number">{{ number_format($s['preview_items'],0,',','.') }}</div>
                <div class="brd-muted">Belum disetujui</div>
            </div></div>
            <div class="col-6 col-lg"><div class="brd-card brd-kpi brd-kpi-withheld">
                <div class="brd-kpi-label">Item ditahan</div>
                <div class="brd-kpi-number">{{ number_format($s['withheld_items'],0,',','.') }}</div>
                <div class="brd-muted">Termasuk {{ $s['mapping_review_items'] }} mapping review</div>
            </div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-7">
                <div class="brd-card p-3 h-100">
                    <h5 class="brd-section-title">Laporan per bulan</h5>
                    <div class="brd-muted mb-2">Klik bulan untuk membatasi periode di dalam snapshot.</div>
                    @foreach($data['months'] as $m)
                        <div class="brd-month-row">
                            <a href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['from' => $m['from'], 'to' => $m['to'], 'tab' => 'reports'])) }}">{{ $m['month'] }}</a>
                            <progress class="brd-bar" value="{{ $m['reports'] }}" max="{{ $maxReports }}" aria-label="Laporan {{ $m['month'] }}"></progress>
                            <strong class="text-end">{{ $m['reports'] }}</strong>
                        </div>
                    @endforeach
                    <div class="table-responsive mt-3">
                        <table class="table table-sm brd-table mb-0">
                            <thead><tr><th>Bulan</th><th>Laporan</th><th>Master mapped</th><th>Preview</th><th>Ditahan</th></tr></thead>
                            <tbody>
                            @foreach($data['months'] as $m)
                                <tr><td>{{ $m['month'] }}<div class="brd-muted">{{ $m['from'] }} — {{ $m['to'] }}</div></td><td class="brd-number">{{ $m['reports'] }}</td><td class="brd-number">{{ $m['mapped_faskes'] }}</td><td class="brd-number">{{ $m['preview_items'] }}</td><td class="brd-number">{{ $m['withheld_items'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-xl-5">
                <div class="brd-card p-3 h-100">
                    <h5 class="brd-section-title">Kelengkapan data snapshot</h5>
                    @if($s['master_total'] !== null)
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small">Master dengan kandidat mapped</span>
                            <strong>{{ $s['mapped_faskes'] }} / {{ $s['master_total'] }}</strong>
                        </div>
                        <progress class="brd-bar mb-2" value="{{ $s['mapped_faskes'] }}" max="{{ max(1,$s['master_total']) }}"></progress>
                    @else
                        <p class="brd-muted">Denominator tidak berlaku untuk filter mapping perlu review.</p>
                    @endif
                    <p class="brd-muted">Tidak ditemukan di snapshot bukan berarti puskesmas belum melaporkan.</p>
                    <div class="d-flex justify-content-between align-items-center mb-1"><span class="small">Item dapat dipreview</span><strong>{{ $s['preview_items'] }} / {{ $s['candidates'] }}</strong></div>
                    <progress class="brd-bar" value="{{ $s['preview_items'] }}" max="{{ max(1,$s['candidates']) }}"></progress>
                    <hr>
                    <h5 class="brd-section-title">Flag kualitas pada periode terpilih</h5>
                    <div class="table-responsive">
                        <table class="table table-sm brd-table mb-0">
                            <thead><tr><th>Flag kandidat</th><th class="text-end">Jumlah</th></tr></thead>
                            <tbody>
                            @forelse($data['flag_counts'] as $flag => $count)
                                <tr><td>{{ $flag }}</td><td class="brd-number">{{ $count }}</td></tr>
                            @empty
                                <tr><td colspan="2" class="brd-muted">Tidak ada flag dalam filter.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <p class="brd-muted mb-0 mt-2">Flag dapat overlap. Item ditahan juga dapat disebabkan mapping terkini atau konflik satu kelompok laporan/obat.</p>
                </div>
            </div>
        </div>

        <div class="brd-card p-3">
            <div class="d-flex flex-wrap align-items-center gap-2 border-bottom pb-2 mb-3">
                @foreach(['coverage' => 'Cakupan puskesmas', 'reports' => 'Daftar LPLPO', 'items' => 'Detail kuantitas'] as $tab => $label)
                    <a class="brd-tab {{ $filters['tab'] === $tab ? 'active' : '' }}" href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['tab' => $tab])) }}">{{ $label }}</a>
                @endforeach
            </div>
            @if($selectedReport)
                <div class="alert alert-info py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Detail: {{ $selectedReport['nama_pkm'] }} · {{ $selectedReport['nomor_lplpo'] }} · {{ $selectedReport['tanggal'] }}</span>
                    <a href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['tab' => 'items'])) }}">Lepas filter laporan</a>
                </div>
            @endif
            <form method="GET" action="{{ route('newlplpo.bekasi.dashboard.technical') }}" class="row g-2 align-items-end mb-3">
                @foreach($baseFilters as $name => $value)
                    @if($name !== 'source' || $filters['tab'] !== 'items')
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                @if($selectedReport)
                    <input type="hidden" name="report" value="{{ $selectedReport['key'] }}">
                @endif
                <div class="col-md-4">
                    <label for="brd-q" class="form-label small">Cari {{ $filters['tab'] === 'items' ? 'obat / KFA / laporan / sarana' : 'puskesmas / kode / laporan' }}</label>
                    <input id="brd-q" type="search" name="q" class="form-control" maxlength="120" value="{{ $filters['q'] ?? '' }}">
                </div>
                @if($filters['tab'] === 'items')
                    <div class="col-md-2">
                        <label for="brd-quality" class="form-label small">Status item</label>
                        <select id="brd-quality" name="quality" class="form-select">
                            <option value="">Semua</option>
                            <option value="preview" @selected(($filters['quality'] ?? '') === 'preview')>Preview</option>
                            <option value="withheld" @selected(($filters['quality'] ?? '') === 'withheld')>Ditahan</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="brd-source" class="form-label small">Kolom sumber stok</label>
                        <select id="brd-source" name="source" class="form-select">
                            @foreach(['ALL','RUTIN','PROGRAM','JKN'] as $source)
                                <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ $source === 'ALL' ? 'Semua' : $source }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto"><button type="submit" class="btn btn-outline-primary">Cari</button></div>
                @if($filters['tab'] === 'items')
                    <div class="col-auto ms-md-auto">
                        <a class="btn btn-outline-success" href="{{ route('newlplpo.bekasi.dashboard.export', array_merge($baseFilters, ['report' => $filters['report'] ?? null, 'q' => $filters['q'] ?? '', 'quality' => $filters['quality'] ?? ''])) }}">CSV sementara</a>
                    </div>
                @endif
            </form>
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                <span class="brd-muted">Pencarian memfilter tabel aktif; kartu dan grafik mengikuti filter periode/wilayah.</span>
                <span class="brd-muted">{{ number_format($rows->total(),0,',','.') }} baris</span>
            </div>
            @if($filters['tab'] === 'coverage')
                @include('newlplpo.bekasi.dashboard.coverage')
            @elseif($filters['tab'] === 'reports')
                @include('newlplpo.bekasi.dashboard.reports')
            @else
                @include('newlplpo.bekasi.dashboard.items')
            @endif
            @include('newlplpo.bekasi.dashboard.pagination')
        </div>
    @endif
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-reporting-dashboard.css') }}?v=1.0.3-preview.1">
@endpush
