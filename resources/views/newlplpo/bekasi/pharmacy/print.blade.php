<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>LPLPO PREVIEW - {{ $access['label'] }} - {{ $month }}</title>
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-pharmacy.css') }}?v=1.0.3.2">
<script src="{{ asset('js/newlplpo/bekasi-pharmacy.js') }}?v=1.0.3.2" defer></script>
</head>
<body class="bph-page bph-print">
    <div class="bph-print-controls">
        <button type="button" data-bph-print>Cetak / Simpan PDF</button>
        <a href="{{ route('newlplpo.bekasi.dashboard.monthly',$scopeParams + ['source'=>$source, 'unit'=>$filters['unit'] ?? '', 'q'=>$filters['q'] ?? '', 'status'=>$filters['status'] ?? '']) }}">Kembali ke laporan</a>
    </div>
    <div class="bph-print-heading">
        <h2>PEMERINTAH KOTA BEKASI</h2>
        <h3>DINAS KESEHATAN · {{ $access['label'] }}</h3>
        <h3>LAPORAN PEMAKAIAN DAN LEMBAR PERMINTAAN OBAT</h3>
        <strong>Periode tanggal LPLPO: {{ \Carbon\Carbon::parse($month.'-01')->locale('id')->translatedFormat('F Y') }}</strong>
    </div>
    <p>Kode Puskesmas: {{ $access['selected'] }} · {{ $period['from'] }} s/d {{ $period['to'] }} · Sumber: {{ $source === 'ALL' ? 'Semua' : $source }} · Effective run #{{ $run->id }} · {{ $rows->count() }} baris · {{ $previewCount }} preview.</p>
    @include('newlplpo.bekasi.pharmacy.notice')
    @if(!empty($filters['q']) || !empty($filters['unit']) || !empty($filters['status']))
        <p>Filter tambahan: pencarian {{ $filters['q'] ?? 'Semua' }}; satuan {{ $filters['unit'] ?? 'Semua' }}; status {{ $filters['status'] ?? 'Semua' }}.</p>
    @endif
    <p>Permintaan dan stok optimum mencakup seluruh sumber.</p>
    @include('newlplpo.bekasi.pharmacy.lplpo-table',['startNumber'=>1])
    <p class="bph-subtle">*Sisa terhitung = stok awal + penerimaan − pemakaian. Tanda — berarti tidak diketahui atau ditahan. Dokumen sementara, tidak berlaku sebagai laporan final atau dokumen yang disahkan. Bulan berdasarkan tanggal LPLPO dalam snapshot, bukan konfirmasi periode pelayanan.</p>
</body>
</html>
