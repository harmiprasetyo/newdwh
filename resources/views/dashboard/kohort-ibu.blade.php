@extends('layouts.dashboard.maindash')
@section('title','Kohort Ibu')
@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/dashboard/kohort-ibu.css') }}?v=0.2.2">
@endpush
@section('content')
<h3>Register Kohort Ibu</h3>
<p class="text-muted">Prototipe validasi FHIR • satu baris per episode kandidat, dalam tahun terpilih.</p>
<form method="GET" class="row g-2 mb-3" action="{{ route('kohort-ibu') }}">
<div class="col-auto"><label for="tahun">Tahun</label><input id="tahun" name="tahun" type="number" class="form-control" value="{{ $year }}" min="2020" max="2100"></div>
<div class="col-auto"><label for="q">Nama ibu</label><input id="q" name="q" class="form-control" value="{{ request('q') }}"></div>
<div class="col-auto align-self-end"><button class="btn btn-primary">Tampilkan</button></div>
</form>
<!-- <div class="alert alert-warning">Data belum tervalidasi untuk pelaporan resmi. — berarti belum tersedia atau belum dipetakan, bukan hasil negatif. Episode tanpa identifier dipisah per kunjungan.</div> -->
<p>{{ $patients->total() }} kandidat pasien • {{ count($rows) }} baris pada halaman ini</p>
@php
    // Satu definisi kolom untuk header dan body agar selalu sejajar.
    $groups = [
        ['label' => 'No.', 'fields' => ['no' => 'No.']],
        ['label' => 'Nama Ibu', 'fields' => ['nama' => 'Nama Ibu']],
        ['label' => 'NIK Ibu', 'fields' => ['nik' => 'NIK Ibu']],
        ['label' => 'Alamat', 'fields' => ['alamat' => 'Alamat']],
        ['label' => 'Sumber Pembiayaan', 'fields' => ['pembiayaan' => 'Sumber Pembiayaan']],
        ['label' => 'Usia Ibu', 'fields' => ['usia' => 'Usia Ibu']],
        ['label' => 'Status GPA', 'fields' => ['gpa' => 'Status GPA']],
        ['label' => 'Jarak Kehamilan', 'fields' => ['jarak' => 'Jarak Kehamilan']],
        ['label' => 'Taksiran Persalinan', 'fields' => ['hpl' => 'Taksiran Persalinan']],
        ['label' => 'TB', 'fields' => ['tb' => 'TB']],
        ['label' => 'LILA', 'fields' => ['lila' => 'LILA']],
        ['label' => 'Skrining Imunisasi', 'fields' => ['status_td' => 'Status Imunisasi Td', 'td' => 'Injeksi Td']],
        ['label' => 'Skrining TBC', 'fields' => ['tbc' => 'Skrining TBC']],
        ['label' => 'Skrining Jiwa', 'fields' => ['jiwa' => 'Skrining Jiwa']],
        ['label' => 'Laboratorium', 'fields' => [
            'hb' => 'Hb (g/dL)', 'golongan' => 'Gol. darah',
            'protein' => 'Protein urin (+/-)', 'glukosa' => 'Glukosa urin (+/-)',
            'hiv' => 'HIV (+/-)', 'sifilis' => 'Sifilis (+/-)', 'hbsag' => 'HBsAg (+/-)',
            'mikroskopis' => 'TBC Mikroskopis (+/-)', 'malaria' => 'Malaria (+/-)', 'lain' => 'Lain-lain',
        ]],
        ['label' => 'Konseling', 'fields' => ['konseling' => 'Konseling']],
        ['label' => 'Komplikasi', 'fields' => ['diagnosis' => 'Komplikasi']],
        ['label' => 'Tata Laksana Kasus Ibu Hamil (tanggal dan jenis tindakan)', 'fields' => ['tindakan' => 'Tata Laksana']],
        ['label' => 'Pemeriksaan Tahun ' . $year, 'fields' => array_combine(
            array_map(fn ($month) => 'm' . $month, range(1, 12)),
            ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
        )],
        ['label' => 'Status Persalinan', 'fields' => ['kelahiran' => 'Tgl/lahir hidup/lahir mati', 'berat_bayi' => 'Berat Bayi Lahir']],
        ['label' => 'Cara, Tempat, dan Penolong Persalinan', 'fields' => ['cara' => 'Cara persalinan', 'tempat' => 'Tempat', 'penolong' => 'Penolong', 'penyulit' => 'Penyulit persalinan']],
        ['label' => 'Pelayanan dan Klasifikasi pada Masa Nifas (KF) (Tanggal, Jenis, dan Hasil Pelayanan)', 'fields' => ['kf1' => 'KF1', 'kf2' => 'KF2', 'kf3' => 'KF3', 'kf4' => 'KF4']],
        ['label' => 'Pelayanan KBPP (tanggal dan metode KB)', 'fields' => ['kbpp' => 'KBPP']],
        ['label' => 'Tata Laksana Kasus pada Masa Nifas (tanggal dan jenis tindakan)', 'fields' => ['tatalaksana_nifas' => 'Tata Laksana Nifas']],
        ['label' => 'Keterangan', 'fields' => ['keterangan' => 'Keterangan']],
    ];
    $columns = [];
    foreach ($groups as $group) {
        $columns += $group['fields'];
    }
    $frozen = ['no', 'nama', 'nik', 'alamat'];
@endphp
<div class="kohort-scroll" tabindex="0" aria-label="Register Kohort Ibu, tabel dapat digeser">
    <table class="table table-bordered table-sm kohort-table" id="kohortTable">
        <thead>
            <tr class="kohort-header-main">
                @foreach($groups as $group)
                    @if(count($group['fields']) === 1)
                        @php $key = array_key_first($group['fields']); @endphp
                        <th rowspan="2" scope="col" data-column="{{ $key }}"
                            class="{{ in_array($key, $frozen, true) ? 'kohort-frozen' : '' }}">
                            {{ $group['label'] }}
                        </th>
                    @else
                        <th colspan="{{ count($group['fields']) }}" scope="colgroup" class="kohort-group">
                            {{ $group['label'] }}
                        </th>
                    @endif
                @endforeach
            </tr>
            <tr class="kohort-header-sub">
                @foreach($groups as $group)
                    @if(count($group['fields']) > 1)
                        @foreach($group['fields'] as $key => $label)
                            <th scope="col" data-column="{{ $key }}">{{ $label }}</th>
                        @endforeach
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                @php
                    // Hanya transformasi tampilan; tidak mengubah data sumber.
                    $display = $row;
                    $display['no'] = $loop->iteration;
                    $gpa = [];
                    foreach (['gravida' => 'G', 'paritas' => 'P', 'abortus' => 'A'] as $field => $prefix) {
                        $gpa[] = $prefix . ': ' . (($row[$field] ?? '') !== '' ? ($row[$field] ?? '—') : '—');
                    }
                    $display['gpa'] = implode(' / ', $gpa);
                    $display['kelahiran'] = implode("\n", array_filter([$row['tanggal_lahir'] ?? null, $row['hasil'] ?? null], fn ($v) => $v !== null && $v !== ''));
                    $weights = [];
                    foreach (['bblr' => '< 2500 g', 'bbnormal' => '≥ 2500 g'] as $field => $label) {
                        if (isset($row[$field]) && $row[$field] !== '') $weights[] = $label . ': ' . $row[$field];
                    }
                    $display['berat_bayi'] = implode("\n", $weights);
                    $notes = [];
                    if (!empty($row['episode'])) $notes[] = 'Episode: ' . $row['episode'];
                    if (!empty($row['pnc'])) $notes[] = "PNC belum diklasifikasi:\n" . $row['pnc'];
                    $display['keterangan'] = implode("\n", $notes);
                @endphp
                <tr>
                    @foreach($columns as $key => $label)
                        <td data-column="{{ $key }}" class="{{ in_array($key, $frozen, true) ? 'kohort-frozen' : '' }}">
                            @if($key === 'diagnosis' && !empty($display[$key]))
                                <small class="text-muted d-block">Diagnosis belum diklasifikasi</small>
                            @elseif($key === 'tindakan' && !empty($display[$key]))
                                <small class="text-muted d-block">Tindakan belum diklasifikasi ANC/PNC</small>
                            @endif
                            {{ isset($display[$key]) && $display[$key] !== '' ? $display[$key] : '—' }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="text-center py-4">Tidak ada kandidat.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-3">{{ $patients->links('pagination::bootstrap-5') }}</div>
@endsection


@push('scripts')
<script src="{{ asset('js/dashboard/kohort-ibu.js') }}?v=0.2.2"
        defer></script>
@endpush
