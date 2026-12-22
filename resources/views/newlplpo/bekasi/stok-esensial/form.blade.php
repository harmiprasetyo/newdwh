@extends('newlplpo.layouts.master')
@section('title', 'Pengaturan Stok & Obat Esensial Bekasi')

@section('content')
<div class="container-fluid py-3 bse-page">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h3 class="bse-heading">{{ $row ? 'Edit Pengaturan' : 'Tambah Pengaturan' }} Stok &amp; Obat Esensial</h3>
            <span class="text-muted">Berlaku untuk seluruh Kota Bekasi · Master obat hasil import SIPO</span>
        </div>
        <a class="btn btn-outline-secondary align-self-start" href="{{ route('newlplpo.bekasi.stok-esensial.index', ['tahun' => $year]) }}">Kembali</a>
    </div>
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif
    <div class="card bse-card bse-form">
        <div class="card-body p-lg-4">
            <form method="POST" action="{{ $row ? route('newlplpo.bekasi.stok-esensial.update', ['id' => $row->id]) : route('newlplpo.bekasi.stok-esensial.store') }}">
                @csrf
                <input type="hidden" name="scope_version" value="city-v1">
                @if($row) @method('PUT') @endif

                <h5 class="bse-section-title mb-3">Identitas obat dan tahun</h5>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="bse-drug">Obat / BMHP</label>
                        @if($row)
                            <input id="bse-drug" class="form-control" readonly value="{{ $row->nama_obat }}">
                        @else
                            <input type="search" class="form-control mb-2" id="bse-drug-search"
                                   aria-label="Cari obat dari master Bekasi" placeholder="Cari nama obat, KFA atau satuan" autocomplete="off">
                            <select class="form-select @error('obat_id') is-invalid @enderror" name="obat_id" id="bse-drug" required>
                                <option value="">Pilih obat dari master Bekasi</option>
                                @foreach($drugs as $drug)
                                    <option value="{{ $drug->id }}" data-kfa="{{ $drug->kode_obat_kfa ?? '—' }}" data-unit="{{ $drug->nama_satuan }}"
                                        @selected((string)old('obat_id') === (string)$drug->id)>
                                        {{ $drug->nama_obat }} · {{ $drug->nama_satuan }} · {{ $drug->kode_obat_kfa ?? 'Tanpa KFA' }} · ID {{ $drug->id }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text" id="bse-drug-count" aria-live="polite">{{ $drugs->count() }} identitas obat tersedia.</div>
                            @error('obat_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if($drugs->isEmpty())<p class="text-muted small">Master obat Bekasi belum tersedia. Jalankan import SIPO terlebih dahulu.</p>@endif
                        @endif
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="bse-kfa">Kode KFA</label>
                        <input id="bse-kfa" class="form-control" value="{{ $row->kode_obat_kfa ?? '—' }}" readonly>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="bse-unit">Satuan</label>
                        <input id="bse-unit" class="form-control" value="{{ $row->nama_satuan ?? '—' }}" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="bse-form-year">Tahun</label>
                        @if($row)
                            <input class="form-control" id="bse-form-year" value="{{ $year }}" readonly>
                        @else
                            <input type="number" class="form-control @error('tahun') is-invalid @enderror" id="bse-form-year" name="tahun" value="{{ old('tahun', $year) }}" min="2000" max="2100" required>
                            @error('tahun')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @endif
                    </div>
                </div>

                <hr class="my-4">
                <h5 class="bse-section-title mb-3">Pengaturan stok dan klasifikasi</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="bse-min">Stok Minimal</label>
                        <input type="text" inputmode="decimal" autocomplete="off" maxlength="21" pattern="[0-9]{1,16}(\.[0-9]{1,4})?"
                               class="form-control @error('stok_minimal') is-invalid @enderror" id="bse-min" name="stok_minimal"
                               value="{{ old('stok_minimal', $row->stok_minimal ?? '') }}" required>
                        @error('stok_minimal')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="bse-opt">Stok Optimum</label>
                        <input type="text" inputmode="decimal" autocomplete="off" maxlength="21" pattern="[0-9]{1,16}(\.[0-9]{1,4})?"
                               class="form-control @error('stok_optimum') is-invalid @enderror" id="bse-opt" name="stok_optimum"
                               value="{{ old('stok_optimum', $row->stok_optimum ?? '') }}" required>
                        @error('stok_optimum')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 small text-muted">Isi dalam satuan obat terpilih, tanpa pemisah ribuan. Gunakan titik untuk desimal. Stok optimum tidak boleh lebih kecil dari stok minimal.</div>
                    <div class="col-md-6">
                        <label class="form-label" for="bse-form-essential">Status obat esensial</label>
                        <select name="obat_esensial" id="bse-form-essential" class="form-select" required>
                            <option value="">Pilih status</option>
                            <option value="1" @selected((string)old('obat_esensial', $row ? (int)$row->obat_esensial : '') === '1')>Obat Esensial</option>
                            <option value="0" @selected((string)old('obat_esensial', $row ? (int)$row->obat_esensial : '') === '0')>Non-esensial</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="bse-form-formulary">Formularium Puskesmas (seluruh Kota Bekasi)</label>
                        <select name="obat_formularium_puskesmas" id="bse-form-formulary" class="form-select" required>
                            <option value="">Pilih status</option>
                            <option value="1" @selected((string)old('obat_formularium_puskesmas', $row ? (int)$row->obat_formularium_puskesmas : '') === '1')>Ya</option>
                            <option value="0" @selected((string)old('obat_formularium_puskesmas', $row ? (int)$row->obat_formularium_puskesmas : '') === '0')>Tidak</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('newlplpo.bekasi.stok-esensial.index', ['tahun' => $year]) }}" class="btn btn-outline-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary" @disabled(!$row && $drugs->isEmpty())>{{ $row ? 'Simpan Perubahan' : 'Simpan' }}</button>
                </div>
            </form>
        </div>
    </div>
    <p class="small text-muted mt-3">Pengaturan ini tidak mengubah stok aktual, master obat hasil import, atau laporan LPLPO.</p>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-stok-esensial.css') }}?v=1.0.5.0">
@endpush
@push('script')
<script src="{{ asset('js/newlplpo/bekasi-stok-esensial.js') }}?v=1.0.5.0" defer></script>
@endpush
