@extends('newlplpo.layouts.master')

@section('title','Detail  LPLPO')

@section('content')

@include('newlplpo.partials.header_detail')
@include('newlplpo.partials.kunjungan_verifikasi')

<div class="card shadow-sm mt-3">

    <div class="card-header bg-success text-white">

        <div class="d-flex justify-content-between">

            <h5 class="mb-0">
                Detail Item Obat
            </h5>

            <span class="badge bg-light text-dark">
                {{ $items->count() }} Item
            </span>

        </div>

    </div>

   <div class="card-body p-3">

        {{-- TAMBAH OBAT --}}

        @if(strtoupper((string) $report->report_status) === 'VERIFIED')

            <div class="mb-3 d-flex justify-content-between align-items-center">

                <div>

                    <h6 class="mb-1">
                        <i class="bi bi-capsule"></i>
                        Daftar Obat
                    </h6>

                    <small class="text-muted">
                        Tambahkan obat yang belum terdapat dalam laporan.
                    </small>

                </div>

                <button
                    type="button"
                    class="btn btn-primary"
                    id="btnTambahObat">

                    <i class="bi bi-plus-circle me-1"></i>
                    Tambah Obat

                </button>

            </div>

        @endif


        <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
            <div><label for="filterProgram" class="form-label">Filter Program</label>
            <select id="filterProgram" class="form-select form-select-sm"><option value="">Semua Program</option>
            @foreach($items->map(fn($item) => optional($item->program)->program_name ?? 'Non Program')->unique()->sort() as $name)
                <option value="{{ $name }}">{{ $name }}</option>
            @endforeach
            </select></div>
            <button type="button" id="resetProgram" class="btn btn-outline-secondary btn-sm">Reset</button>
            <span id="programCount" class="text-muted small" aria-live="polite"></span>
        </div>
        <div class="border rounded bg-light p-2 mb-3 small">
            <strong>Petunjuk Pengisian:</strong> <span class="pemberian-example">100</span> Klik angka Pemberian PKD untuk mengedit.
            Enter / klik di luar input untuk menyimpan; Escape untuk membatalkan.
            <span class="text-secondary">◌ Menyimpan</span> · <span class="text-success">✓ Tersimpan</span> · <span class="text-danger">! Gagal (klik untuk ulangi)</span>.
            Nilai JKN tidak berubah.
            <div id="pemberianMessage" role="status" aria-live="polite"></div>
        </div>
        <div class="table-responsive pemberian-scroll" tabindex="0" aria-label="Tabel detail pemberian obat">

            <table id="pemberianTable" class="table table-bordered table-hover table-sm mb-0">
                  <thead>

                <tr class="table-success text-center">

                    <th rowspan="2">No</th>
                    <th rowspan="2">Program</th>
                    <th rowspan="2">Kode</th>
                    <th rowspan="2">Nama Obat</th>
                    <th rowspan="2">Sat</th>

                    <th rowspan="2">Obat<br>Esensial</th>
                    <th rowspan="2">Formularium Puskesmas</th>

                    <th colspan="2">Stok Awal</th>
                    <th colspan="2">Penerimaan</th>
                    <th colspan="2">Persediaan</th>
                    <th colspan="2">Pemakaian</th>

                    <th colspan="2">Expired</th>

                    <th colspan="2">Stok Akhir</th>

                    <th rowspan="2">Min</th>
                    <th rowspan="2">Opt</th>

                    <th rowspan="2">Permintaan</th>
                    <th rowspan="2">Pemberian</th>


                </tr>

                <tr class="table-success text-center">

                    <th>PKD</th>
                    <th>JKN</th>

                    <th>PKD</th>
                    <th>JKN</th>

                    <th>PKD</th>
                    <th>JKN</th>

                    <th>PKD</th>
                    <th>JKN</th>
                      <th>PKD</th>
                    <th>JKN</th>

                    <th>PKD</th>
                    <th>JKN</th>


                </tr>

                </thead>

                <tbody>
@php
    $program = '';
@endphp

@foreach($items as $no => $item)

    @php
        $programName = optional($item->program)->program_name ?? 'Non Program';
    @endphp

    @if($program != $programName)

        @if(strtolower($programName) != 'non program')

            <tr class="table-primary program-group" data-program="{{ $programName }}">
                <td colspan="23">
                    <strong>{{ $programName }}</strong>
                </td>
            </tr>

        @endif

        @php
            $program = $programName;
        @endphp

    @endif

    @include('newlplpo.partials.row_item_pemberian')

@endforeach

</tbody>

            </table>

        </div>

    </div>

</div>


@if(strtoupper((string) $report->report_status) === 'VERIFIED')
<!-- Button -->
<div class="card mt-3">

    <div class="card-body text-end">

        <button
            class="btn btn-success"
            id="btnFinal">

            <i class="bi bi-check-circle"></i>

            Selesaikan Pemberian

        </button>

    </div>

</div>



@endif



@if(strtoupper((string) $report->report_status) === 'VERIFIED')

<div class="modal fade"
     id="modalTambahObat"
     tabindex="-1"
     aria-hidden="true">

    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <form id="frmTambahObat">

                @csrf

                <input
                    type="hidden"
                    name="report_id"
                    value="{{ $report->id }}">

                <div class="modal-header bg-primary text-white">

                    <h5 class="modal-title">

                        <i class="bi bi-capsule me-2"></i>

                        Tambah Obat ke Laporan

                    </h5>

                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <div class="alert alert-info">

                        <i class="bi bi-info-circle me-1"></i>

                        Obat yang ditambahkan akan langsung masuk
                        ke laporan LPLPO ini.

                    </div>


                    {{-- OBAT --}}

                    <div class="mb-3">

                        <label class="form-label fw-bold">

                            Nama Obat

                            <span class="text-danger">*</span>

                        </label>

                        <select
                            name="kode_obat"
                            id="tambah_kode_obat"
                            class="form-select"
                            required>

                            <option value="">
                                -- Pilih Obat --
                            </option>

                            @foreach($masterObats as $obat)

                                <option
                                    value="{{ $obat->kode_obat }}"
                                    data-nama="{{ $obat->nama_obat }}"
                                    data-satuan="{{ $obat->satuan }}">

                                    {{ $obat->nama_obat }}
                                    - {{ $obat->kode_obat }}

                                </option>

                            @endforeach

                        </select>

                    </div>


                    {{-- INFO OBAT --}}

                    <div
                        id="infoObatTambah"
                        class="alert alert-light border d-none">

                        <div class="row">

                            <div class="col-md-8">

                                <small class="text-muted">
                                    Nama Obat
                                </small>

                                <div
                                    id="infoNamaObat"
                                    class="fw-bold">
                                </div>

                            </div>

                            <div class="col-md-4">

                                <small class="text-muted">
                                    Satuan
                                </small>

                                <div
                                    id="infoSatuanObat"
                                    class="fw-bold">
                                </div>

                            </div>

                        </div>

                    </div>


                    {{-- PROGRAM --}}

                    <div class="mb-3">

                        <label class="form-label fw-bold">

                            Nama Program

                            <span class="text-danger">*</span>

                        </label>

                        <select
                            name="program_id"
                            id="tambah_program_id"
                            class="form-select"
                            required>

                            <option value="">
                                -- Pilih Program --
                            </option>

                            @foreach($programs as $program)

                                <option value="{{ $program->id }}">

                                    {{ $program->program_name }}

                                </option>

                            @endforeach

                        </select>

                    </div>


                    {{-- JUMLAH PEMBERIAN --}}

                    <div class="mb-3">

                        <label class="form-label fw-bold">

                            Jumlah Pemberian

                            <span class="text-danger">*</span>

                        </label>

                        <input
                            type="number"
                            name="jumlah_pemberian"
                            id="jumlah_pemberian"
                            class="form-control form-control-lg"
                            min="1"
                            value="0"
                            required>

                        <small class="text-muted">

                            Jumlah akan dimasukkan sebagai
                            Pemberian PKD.

                        </small>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                        <i class="bi bi-x-circle me-1"></i>

                        Batal

                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        id="btnSimpanTambahObat">

                        <i class="bi bi-save me-1"></i>

                        Simpan Obat

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

@endif

@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/pemberian-detail.css') }}">
@endpush
@push('script')
<div id="pemberianConfig" hidden
    data-finish="{{ route('newlplpo.pemberian.finish', $report->id) }}"
    data-index="{{ route('newlplpo.pemberian.index') }}"
    data-add="{{ route('newlplpo.pemberian.tambah-obat', $report->id) }}"
    data-token="{{ csrf_token() }}"></div>
<script src="{{ asset('js/newlplpo/pemberian-detail.js') }}"></script>
@endpush
