@extends('newlplpo.layouts.master')
@section('title', 'Analisis Alias Duplicate LPLPO Bekasi')

@section('content')
<div class="container-fluid py-3 bq-page">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">Analisis Alias Duplicate LPLPO Bekasi</h4>
            <p class="text-muted mb-0">Pemeriksaan lintas kode sarana pada kandidat effective dengan master faskes yang sama.</p>
        </div>
        <a class="btn btn-outline-secondary align-self-start" href="{{ route('newlplpo.bekasi.quality.index', $run ? ['run' => $run->id, 'type' => 'ALIAS_DUPLICATE'] : []) }}">Kembali ke review kualitas</a>
    </div>
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    @if(!$run)
        <div class="alert alert-info">Belum ada effective run.</div>
    @else
        <div class="bq-status mb-3">
            <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
            <span class="badge bg-secondary">READ_ONLY</span>
            <span>Effective run #{{ $run->id }} · Snapshot #{{ $run->snapshot_run_id }} vs #{{ $run->compare_run_id }}</span>
            <span class="text-muted">{{ $run->scope }}</span>
        </div>
        <div class="row g-3 mb-3">
            @foreach([
                'Kandidat alias' => $summary['alias_candidate_count'],
                'Master faskes' => $summary['master_count'],
                'Pola hanya lintas kode' => $summary['cross_code_only'],
                'Perlu review lanjutan' => $summary['needs_review'] + $summary['same_code_multi_identity'] + $summary['evidence_mismatch'],
                'Raw unik (per kandidat)' => $summary['alias_distinct_raw_sum'],
                'Kemunculan snapshot' => $summary['alias_occurrences'],
            ] as $label => $total)
                <div class="col-6 col-lg"><div class="card bq-card h-100"><div class="card-body">
                    <div class="text-muted small">{{ $label }}</div>
                    <div class="bq-num">{{ number_format($total, 0, ',', '.') }}</div>
                </div></div></div>
            @endforeach
        </div>
        <div class="bq-info mb-3">
            <strong>Audit evidence: {{ $summary['verification'] }}</strong>
            <div class="small">Effective builder sudah mengelompokkan raw dengan identitas kanonis dan kuantitas yang sama. Pola hanya lintas kode belum membuktikan satu transaksi secara bisnis. Tidak ada perubahan issue, kandidat, raw, master, atau laporan.</div>
            <div class="small mt-1">Selisih hitungan raw terhadap satu kandidat: {{ number_format($summary['raw_rows_above_one_per_candidate'], 0, ',', '.') }} baris; kemunculan tambahan atas raw unik: {{ number_format($summary['occurrences_above_distinct_raw'], 0, ',', '.') }}. Ini jumlah baris, bukan total obat.</div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-lg-7">
                <div class="card bq-card h-100"><div class="card-body">
                    <h5>Klasifikasi kandidat</h5>
                    @foreach([
                        'CROSS_CODE_ONLY' => ['cross_code_only', 'Kode sarana berbeda, bukti kuantitas sama, tanpa flag tambahan'],
                        'NEEDS_REVIEW' => ['needs_review', 'Ada flag, perbedaan metadata atau perubahan mapping'],
                        'SAME_CODE_MULTI_IDENTITY' => ['same_code_multi_identity', 'Satu kode dipakai beberapa identitas sarana'],
                        'EVIDENCE_MISMATCH' => ['evidence_mismatch', 'Integrity error pada kandidat atau lineage'],
                    ] as $class => $pair)
                        <div class="bq-issue-row">
                            <div>
                                <a href="{{ route('newlplpo.bekasi.quality.alias-duplicates.index', ['run' => $run->id, 'class' => $class]) }}">{{ $class }}</a>
                                <div class="small text-muted">{{ $pair[1] }}</div>
                            </div>
                            <strong>{{ number_format($summary[$pair[0]], 0, ',', '.') }}</strong>
                            <progress class="bq-progress" value="{{ $summary[$pair[0]] }}" max="{{ max(1, $summary['alias_candidate_count']) }}"></progress>
                        </div>
                    @endforeach
                </div></div>
            </div>
            <div class="col-lg-5">
                <div class="card bq-card h-100"><div class="card-body">
                    <h5>Flag tambahan</h5>
                    <div class="table-responsive"><table class="table table-sm bq-table mb-1">
                        <thead><tr><th>Flag</th><th class="text-end">Kandidat</th></tr></thead>
                        <tbody>
                        @forelse($coflags as $flag => $n)
                            <tr><td>{{ $flag }}</td><td class="text-end">{{ number_format($n, 0, ',', '.') }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-muted">Tidak ada flag tambahan.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    <p class="small text-muted mb-0">Satu kandidat dapat memiliki lebih dari satu flag.</p>
                </div></div>
            </div>
        </div>
        <div class="card bq-card mb-3"><div class="card-body">
            <h5>Kombinasi kode sarana per master</h5>
            <p class="small text-muted">Menampilkan {{ min(20, count($codeSets)) }} kombinasi teratas dari {{ count($codeSets) }}. Frekuensi tidak menetapkan kode sarana yang benar.</p>
            <div class="table-responsive">
                <table class="table table-sm table-hover bq-table mb-0">
                    <thead><tr><th>Master / puskesmas</th><th>Daftar kode sarana</th><th>Kandidat</th><th>Raw</th><th>Obs</th><th>Review</th></tr></thead>
                    <tbody>
                    @forelse(array_slice($codeSets, 0, 20) as $g)
                        <tr>
                            <td><a href="{{ route('newlplpo.bekasi.quality.alias-duplicates.index', ['run' => $run->id, 'master' => $g['master']]) }}">{{ $g['nama_pkm'] }}</a><div class="small text-muted">{{ $g['master'] }}</div></td>
                            <td>{{ implode(' | ', $g['codes']) }}</td>
                            <td class="text-end">{{ $g['candidates'] }}</td><td class="text-end">{{ $g['raw'] }}</td>
                            <td class="text-end">{{ $g['occurrences'] }}</td><td class="text-end">{{ $g['review'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted text-center">Tidak ada alias.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div></div>
        <div class="card bq-card mb-3"><div class="card-body">
            <form class="row g-3 align-items-end" action="{{ route('newlplpo.bekasi.quality.alias-duplicates.index') }}" method="GET">
                <div class="col-md-3">
                    <label for="ad-run" class="form-label">Effective run</label>
                    <select id="ad-run" name="run" class="form-select">
                        @foreach($runs as $entry)
                            <option value="{{ $entry->id }}" @selected($entry->id == $run->id)>#{{ $entry->id }} · {{ $entry->scope }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="ad-class" class="form-label">Klasifikasi</label>
                    <select id="ad-class" name="class" class="form-select">
                        <option value="">Semua</option>
                        @foreach($classes as $class)
                            <option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="ad-master" class="form-label">Master faskes</label>
                    <select id="ad-master" name="master" class="form-select">
                        <option value="">Semua</option>
                        @foreach($masterOptions as $master)
                            <option value="{{ $master['master'] }}" @selected(($filters['master'] ?? '') === $master['master'])>{{ $master['nama_pkm'] }} · {{ $master['master'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="ad-q" class="form-label">Cari obat/kode/laporan</label>
                    <input type="search" id="ad-q" name="q" class="form-control" maxlength="120" value="{{ $filters['q'] ?? '' }}">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Filter</button>
                    <a class="btn btn-outline-secondary" href="{{ route('newlplpo.bekasi.quality.alias-duplicates.index', ['run' => $run->id]) }}">Reset</a>
                </div>
            </form>
        </div></div>
        <div class="card bq-card"><div class="card-body">
            <div class="d-flex justify-content-between flex-wrap gap-2 align-items-center mb-3">
                <h5 class="mb-0">Daftar kandidat alias</h5>
                <span class="small text-muted">{{ $rows->total() }} kandidat sesuai filter</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover bq-table align-middle">
                    <thead><tr><th>Issue / item</th><th>Puskesmas</th><th>Obat / laporan</th><th>ED</th><th>Kode sarana</th><th>Identitas / raw / obs</th><th>Klasifikasi</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @forelse($rows as $r)
                        <tr>
                            <td>#{{ $r['issue_id'] }} / #{{ $r['item_id'] }}</td>
                            <td>{{ $r['nama_pkm'] }}<div class="small text-muted">{{ $r['master'] }}</div></td>
                            <td>{{ $r['nama_obat'] }} <span class="small text-muted">{{ $r['satuan'] }}</span><div class="small text-muted">{{ $r['nomor_lplpo'] }}</div></td>
                            <td class="text-nowrap">{{ $r['expired_date'] ?? 'NULL' }}</td>
                            <td>{{ implode(' | ', $r['codes']) }}</td>
                            <td>{{ $r['source_count'] }} / {{ $r['raw_count'] }} / {{ $r['occurrences'] }}</td>
                            <td>
                                <span class="badge {{ $r['classification'] === 'CROSS_CODE_ONLY' ? 'bg-secondary' : ($r['classification'] === 'EVIDENCE_MISMATCH' ? 'bg-danger' : 'bg-warning text-dark') }}">{{ $r['classification'] }}</span>
                                @foreach(array_merge($r['integrity_errors'], $r['review_reasons']) as $reason)
                                    <span class="bq-flag">{{ $reason }}</span>
                                @endforeach
                            </td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('newlplpo.bekasi.quality.alias-duplicates.show', ['run' => $run->id, 'item' => $r['item_id']]) }}">Periksa</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada kandidat sesuai filter.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @include('newlplpo.bekasi.quality.pagination', ['paginator' => $rows])
        </div></div>
    @endif
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3c1">
@endpush
