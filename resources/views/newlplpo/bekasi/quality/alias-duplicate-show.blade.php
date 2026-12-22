@extends('newlplpo.layouts.master')
@section('title', 'Detail Alias Duplicate LPLPO Bekasi')
@section('content')
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Detail Alias Duplicate #{{ $row['item_id'] }}</h4>
            <p class="text-muted mb-0">{{ $row['nama_pkm'] }} · {{ $row['nama_obat'] }} · {{ $row['satuan'] }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-self-start">
            <a class="btn btn-outline-primary" href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $row['issue_id']]) }}">Review kualitas / lineage</a>
            <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.alias-duplicates.index', ['run' => $run->id]) }}">Kembali ke daftar</a>
        </div>
    </div>
    <div class="bq-status mb-3">
        <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
        <span class="badge bg-secondary">READ_ONLY</span>
        <span>Effective run #{{ $run->id }}</span>
        <span class="badge {{ $row['classification'] === 'EVIDENCE_MISMATCH' ? 'bg-danger' : 'bg-secondary' }}">{{ $row['classification'] }}</span>
        <span>Issue #{{ $row['issue_id'] }} · {{ $row['issue_status'] }}</span>
    </div>
    <div class="row g-3 mb-3">
        @foreach([
            'Kandidat effective' => 1,
            'Kode sarana berbeda' => count($row['codes']),
            'Identitas sarana' => $row['source_count'],
            'Raw unik' => $row['raw_count'],
            'Kemunculan target' => $row['occurrences'],
            'Kemunculan pembanding' => $row['compare_occurrences'],
        ] as $label => $n)
            <div class="col-6 col-lg"><div class="card bq-card h-100"><div class="card-body">
                <div class="small text-muted">{{ $label }}</div><div class="bq-num">{{ number_format($n, 0, ',', '.') }}</div>
            </div></div></div>
        @endforeach
    </div>
    <div class="card bq-card mb-3"><div class="card-body">
        <dl class="row mb-0">
            <dt class="col-md-3">Master faskes saat build</dt><dd class="col-md-9">{{ $row['master'] ?? 'NULL' }}</dd>
            <dt class="col-md-3">Nomor LPLPO / tanggal</dt><dd class="col-md-9">{{ $row['nomor_lplpo'] }} · {{ $row['tanggal'] }}</dd>
            <dt class="col-md-3">ED</dt><dd class="col-md-9">{{ $row['expired_date'] ?? 'NULL' }}</dd>
            <dt class="col-md-3">Flag awal</dt><dd class="col-md-9">{{ implode(', ', $row['flags']) }}</dd>
            <dt class="col-md-3">Perbedaan selain kode/nama sarana</dt><dd class="col-md-9">{{ implode(', ', $row['changed_fields']) ?: 'Tidak ditemukan pada payload terbaca' }}</dd>
        </dl>
        @if($row['integrity_errors'])
            <div class="alert alert-danger mb-2">{{ implode(', ', $row['integrity_errors']) }}. Simulasi dinonaktifkan.</div>
        @endif
        @if($row['review_reasons'])
            <div class="alert alert-warning mb-0">Alasan review: {{ implode(', ', $row['review_reasons']) }}</div>
        @elseif(!$row['integrity_errors'])
            <div class="bq-info mt-2">Pola hanya lintas kode terdeteksi pada bukti target. Ini belum menetapkan bahwa kedua sumber adalah satu transaksi bisnis yang sah.</div>
        @endif
    </div></div>
    <div class="card bq-card mb-3"><div class="card-body">
        <h5>Identitas sarana dan mapping</h5>
        <div class="table-responsive"><table class="table table-hover bq-table">
            <thead><tr><th>Source ID</th><th>Kode sarana</th><th>Nama PKM</th><th>Master saat build</th><th>Master sekarang</th><th>Raw IDs</th><th>Obs</th></tr></thead>
            <tbody>
            @foreach($row['sources'] as $s)
                <tr>
                    <td>#{{ $s['id'] }}</td><td>{{ $s['code'] }}</td><td>{{ $s['name'] }}</td>
                    <td>{{ $s['master_at_build'] ?? 'NULL' }}</td><td>{{ $s['current_master'] ?? 'NULL' }}</td>
                    <td>{{ implode(', ', $s['raw_ids']) }}</td><td>{{ $s['occurrences'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <p class="small text-muted mb-0">Mapping sekarang ditampilkan untuk deteksi perubahan, bukan untuk menulis ulang mapping effective run.</p>
    </div></div>
    <div class="card bq-card mb-3"><div class="card-body">
        <h5>Lineage raw per kode sarana</h5>
        <p class="small text-muted">Satu baris per raw unik pada snapshot target. Posisi menunjukkan salah satu kemunculan, jumlah obs menunjukkan seluruh kemunculan raw tersebut pada kandidat ini.</p>
        <div class="table-responsive"><table class="table table-bordered bq-table">
            <thead><tr><th>Raw</th><th>Identitas</th><th>Nama fasyankes raw</th><th>PKM raw</th><th>Halaman:posisi</th><th>Obs</th><th>Permintaan</th><th>Payload</th></tr></thead>
            <tbody>
            @foreach($rawRows as $raw)
                <tr>
                    <td>#{{ $raw['raw_id'] }}</td><td>{{ $raw['code'] }} / #{{ $raw['source_id'] }}</td>
                    <td>{{ $raw['source_name'] ?? '-' }}</td><td>{{ $raw['pkm'] ?? '-' }}</td>
                    <td>{{ $raw['page'] ?? '-' }}:{{ $raw['position'] ?? '-' }}</td><td>{{ $raw['occurrences'] }}</td>
                    <td>{{ $raw['quantities']['permintaan'] ?? 'NULL' }}</td>
                    <td>
                        @if(isset($raw['error']))
                            <span class="text-danger">Bukti tidak terbaca</span>
                        @endif
                        <a target="_blank" rel="noopener noreferrer" href="{{ route('newlplpo.bekasi.quality.raw', ['run' => $run->id, 'issue' => $row['issue_id'], 'member' => $raw['member_id']]) }}">JSON</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @include('newlplpo.bekasi.quality.pagination', ['paginator' => $rawRows])
    </div></div>
    <div class="card bq-card mb-3"><div class="card-body">
        <h5>Perbandingan kuantitas raw</h5>
        <p class="small text-muted">Dibandingkan terhadap kandidat effective untuk halaman raw yang sedang ditampilkan. Tanda kuning menunjukkan perbedaan; NULL bukan nol.</p>
        <div class="table-responsive"><table class="table table-bordered bq-table bq-compare">
            <thead><tr><th class="bq-sticky">Field</th><th>Kandidat #{{ $row['item_id'] }}</th>
                @foreach($rawRows as $raw)
                    <th>Raw #{{ $raw['raw_id'] }}<div class="small text-muted">{{ $raw['code'] }}</div></th>
                @endforeach
            </tr></thead>
            <tbody>
            @foreach($row['quantities'] as $field => $value)
                <tr>
                    <th class="bq-sticky">{{ $fields[$field] ?? $field }}</th>
                    <td class="text-end">{{ $value ?? 'NULL' }}</td>
                    @foreach($rawRows as $raw)
                        @php
                            $available = array_key_exists($field, $raw['quantities']);
                            $rawValue = $available ? $raw['quantities'][$field] : null;
                        @endphp
                        <td class="text-end {{ !$available || $rawValue !== $value ? 'table-warning' : '' }}">{{ $available ? ($rawValue ?? 'NULL') : 'Tidak terbaca' }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div></div>
    <div class="card bq-card"><div class="card-body">
        <h5>Simulasi dampak penjumlahan mentah</h5>
        <div class="bq-info mb-3">
            Satuan: {{ $row['satuan'] }}. Perbandingan aritmetika satu kandidat dengan penjumlahan {{ $row['raw_count'] }} raw unik atau {{ $row['occurrences'] }} kemunculan snapshot. Selisih bertanda menunjukkan hasil skenario dikurangi kandidat; bukan stok yang disetujui. Tidak menjumlahkan kuantitas lintas obat, ED, atau laporan.
        </div>
        @if($row['simulation'] !== null)
            <div class="table-responsive"><table class="table table-bordered bq-table">
                <thead><tr><th>Field</th><th>Kandidat x1</th><th>Raw x{{ $row['raw_count'] }}</th><th>Selisih raw</th><th>Obs x{{ $row['occurrences'] }}</th><th>Selisih obs</th></tr></thead>
                <tbody>
                @foreach($row['simulation'] as $field => $v)
                    <tr>
                        <th>{{ $fields[$field] ?? $field }}</th>
                        <td class="text-end">{{ $v['candidate'] ?? 'NULL' }}</td>
                        <td class="text-end">{{ $v['raw_sum'] ?? 'NULL' }}</td>
                        <td class="text-end table-warning">{{ $v['raw_difference'] ?? 'NULL' }}</td>
                        <td class="text-end">{{ $v['observation_sum'] ?? 'NULL' }}</td>
                        <td class="text-end">{{ $v['observation_difference'] ?? 'NULL' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @else
            <div class="alert alert-danger mb-0">Simulasi tidak tersedia karena evidence tidak konsisten.</div>
        @endif
    </div></div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3c1">
@endpush
