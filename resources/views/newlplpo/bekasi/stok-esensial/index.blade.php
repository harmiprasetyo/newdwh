@extends('newlplpo.layouts.master')
@section('title', 'Stok & Obat Esensial Bekasi')

@section('content')
<div class="container-fluid py-3 bse-page">
    <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h3 class="bse-heading">Stok &amp; Obat Esensial</h3>
            <div class="text-muted">Satu master pengaturan stok untuk seluruh Kota Bekasi</div>
        </div>
        <a class="btn btn-primary" href="{{ route('newlplpo.bekasi.stok-esensial.create', ['tahun' => $year]) }}">
            + Tambah Data
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="card bse-card mb-3"><div class="card-body">
        <form class="row g-3 align-items-end" method="GET" action="{{ route('newlplpo.bekasi.stok-esensial.index') }}">
            <div class="col-md-2">
                <label for="bse-year" class="form-label">Tahun</label>
                <input type="number" class="form-control" name="tahun" id="bse-year" min="2000" max="2100" value="{{ $year }}" required>
            </div>
            <div class="col-md-2">
                <label for="bse-essential" class="form-label">Esensial</label>
                <select class="form-select" name="esensial" id="bse-essential">
                    <option value="">Semua</option>
                    <option value="1" @selected($essential === '1')>Esensial</option>
                    <option value="0" @selected($essential === '0')>Non-esensial</option>
                </select>
            </div>
            <div class="col-md-5">
                <label for="bse-q" class="form-label">Cari obat / KFA</label>
                <input type="search" class="form-control" id="bse-q" name="q" maxlength="100" value="{{ $q }}" placeholder="Nama atau kode KFA">
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" type="submit">Tampilkan</button>
            </div>
        </form>
    </div></div>

    <div class="card bse-card mb-3">
        <details>
            <summary class="bse-copy-title">Salin pengaturan ke tahun lain</summary>
            <div class="card-body pt-0">
                <p class="small text-muted mb-3">Salin master seluruh Kota Bekasi. Pengaturan pada tahun tujuan yang sudah ada tidak ditimpa.</p>
                <form method="POST" action="{{ route('newlplpo.bekasi.stok-esensial.duplicate') }}"
                      class="row g-3 align-items-end" data-bse-confirm="Salin pengaturan stok ke tahun tujuan? Data yang sudah ada tidak ditimpa.">
                    @csrf
                    <input type="hidden" name="scope_version" value="city-v1">
                    <div class="col-md-2">
                        <label class="form-label" for="bse-copy-from">Tahun asal</label>
                        <input class="form-control" type="number" min="2000" max="2100" id="bse-copy-from" name="tahun_asal" value="{{ $year }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="bse-copy-to">Tahun tujuan</label>
                        <input class="form-control" type="number" min="2000" max="2100" id="bse-copy-to" name="tahun_tujuan" value="{{ $year < 2100 ? $year + 1 : $year - 1 }}" required>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-outline-primary" type="submit">Salin Pengaturan</button>
                    </div>
                </form>
            </div>
        </details>
    </div>

    <div class="card bse-card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h5 class="mb-0">Daftar Pengaturan Stok</h5>
                <div class="small text-muted">{{ $year }} · {{ number_format($rows->total(), 0, ',', '.') }} data</div>
            </div>
            <div class="table-responsive bse-table-scroll">
                <table class="table table-hover align-middle bse-table mb-0">
                    <thead>
                        <tr>
                            <th>No</th><th>Kode KFA</th><th>Nama Obat / BMHP</th><th>Satuan</th>
                            <th class="text-end">Stok Minimal</th><th class="text-end">Stok Optimum</th>
                            <th>Esensial</th><th>Formularium</th><th>Tahun</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>{{ ($rows->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="text-nowrap">{{ $row->kode_obat_kfa ?? '—' }}</td>
                            <td class="bse-obat-name">{{ $row->nama_obat }}</td>
                            <td>{{ $row->nama_satuan }}</td>
                            <td class="text-end bse-number">{{ \App\Services\NewLplpo\BekasiQuantityMath::format((string)$row->stok_minimal) }}</td>
                            <td class="text-end bse-number">{{ \App\Services\NewLplpo\BekasiQuantityMath::format((string)$row->stok_optimum) }}</td>
                            <td><span class="bse-tag {{ $row->obat_esensial ? 'bse-yes' : 'bse-no' }}">{{ $row->obat_esensial ? 'Ya' : 'Tidak' }}</span></td>
                            <td><span class="bse-tag {{ $row->obat_formularium_puskesmas ? 'bse-yes' : 'bse-no' }}">{{ $row->obat_formularium_puskesmas ? 'Ya' : 'Tidak' }}</span></td>
                            <td>{{ $row->tahun }}</td>
                            <td>
                                <div class="d-flex gap-1">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('newlplpo.bekasi.stok-esensial.edit', ['id' => $row->id]) }}">Edit</a>
                                    <form method="POST" action="{{ route('newlplpo.bekasi.stok-esensial.destroy', ['id' => $row->id]) }}"
                                          data-bse-confirm="Hapus pengaturan {{ $row->nama_obat }} Kota Bekasi, tahun {{ $row->tahun }}? Master obat dan laporan tidak dihapus.">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="scope_version" value="city-v1">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted py-5">Belum ada pengaturan stok sesuai filter. Gunakan Tambah Data untuk membuat pengaturan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())
                <div class="mt-3">{{ $rows->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-stok-esensial.css') }}?v=1.0.5.0">
@endpush
@push('script')
<script src="{{ asset('js/newlplpo/bekasi-stok-esensial.js') }}?v=1.0.5.0" defer></script>
@endpush
