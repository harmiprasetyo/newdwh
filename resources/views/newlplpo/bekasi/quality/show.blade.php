@extends('newlplpo.layouts.master')
@section('title', 'Detail Temuan LPLPO Bekasi')

@section('content')
@php($candidate = $selected ?? (object) ($details['candidate'] ?? []))
<div class="container-fluid py-3 bq-page">
    <div class="mb-3">
        <a href="{{ route('newlplpo.bekasi.quality.index', ['run' => $run->id, 'type' => $issue->issue_code]) }}" class="btn btn-sm btn-outline-secondary mb-3">Kembali ke daftar {{ $issue->issue_code }}</a>
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">
            <div>
                <h4 class="mb-1">{{ $candidate->nama_obat ?? 'Kandidat pembanding' }}</h4>
                <div class="text-muted">{{ $candidate->nama_pkm ?? '—' }} · {{ $candidate->nomor_lplpo ?? '—' }} · {{ $candidate->tanggal ?? '—' }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge {{ $issue->severity === 'HIGH' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $issue->severity }}</span>
                <span class="badge bg-warning text-dark">{{ $run->reporting_status }}</span>
            </div>
        </div>
        <div class="bq-status mt-3">
            <strong>Issue #{{ $issue->id }} · {{ $issue->issue_code }}</strong>
            <span>Status: {{ $issue->status }}</span>
            <span>Effective run #{{ $run->id }}</span>
        </div>
    </div>
    @if(session('quality_success'))
        <div class="alert alert-success" role="status">{{ session('quality_success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    @if($items->isNotEmpty())
        <div class="card bq-card mb-3">
            <div class="card-body">
                <h5>Perbandingan kandidat dalam kelompok identitas yang sama</h5>
                <p class="text-muted small mb-2">Dibandingkan berdasarkan faskes, nomor LPLPO, tanggal dan obat/satuan. Tanggal kedaluwarsa dan nilai kuantitas tetap dipisahkan. {{ $items->count() }} kandidat; {{ count($changes) }} field memiliki perbedaan.</p>
                @if(count($changes))
                    <div class="bq-info mb-3">Field yang berbeda:
                        @foreach($changes as $field)
                            <span class="badge bg-warning text-dark">{{ $fields[$field] }}</span>
                        @endforeach
                    </div>
                @endif
                <div class="table-responsive">
                    <table class="table table-bordered align-middle bq-compare mb-0">
                        <thead><tr>
                            <th scope="col" class="bq-sticky">Field</th>
                            @foreach($items as $item)
                                <th scope="col" class="{{ $selected && $selected->id == $item->id ? 'bq-selected' : '' }}">
                                    <a href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $issue->id, 'candidate' => $item->id]) }}">Item #{{ $item->id }}</a>
                                    @if($item->id == $issue->effective_item_id)<span class="badge bg-secondary">Terkait issue</span>@endif
                                    <div class="small">{{ $item->satuan }} · {{ $item->kode_obat_kfa ?? 'KFA kosong' }}</div>
                                </th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach($fields as $field => $label)
                            <tr class="{{ in_array($field, $changes, true) ? 'bq-changed' : '' }}">
                                <th scope="row" class="bq-sticky">{{ $label }}</th>
                                @foreach($items as $item)
                                    <td class="text-end text-nowrap">{{ $item->{$field} ?? 'NULL' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        <tr><th scope="row" class="bq-sticky">Kemunculan snapshot target</th>@foreach($items as $item)<td>{{ $item->occurrence_count }}</td>@endforeach</tr>
                        <tr><th scope="row" class="bq-sticky">Kemunculan snapshot pembanding</th>@foreach($items as $item)<td>{{ $item->compare_occurrence_count }}</td>@endforeach</tr>
                        <tr><th scope="row" class="bq-sticky">Distinct raw</th>@foreach($items as $item)<td>{{ $item->distinct_raw_count }}</td>@endforeach</tr>
                        <tr><th scope="row" class="bq-sticky">Penanda kualitas</th>
                            @foreach($items as $item)
                                <td><div class="d-flex flex-wrap gap-1">
                                    @foreach($groupIssues->get($item->id, collect()) as $flagIssue)
                                        <a class="bq-flag {{ $flagIssue->id == $issue->id ? 'bq-active-issue' : '' }}" href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $flagIssue->id]) }}">{{ $flagIssue->issue_code }}</a>
                                    @endforeach
                                </div></td>
                            @endforeach
                        </tr>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0 mt-2">NULL berbeda dari nol. Baris kuning menunjukkan variasi nilai dalam kelompok, bukan rekomendasi kandidat yang benar.</p>
            </div>
        </div>
        <div class="card bq-card mb-3">
            <div class="card-body">
                <h5>Lineage kandidat #{{ $selected->id }}</h5>
                <p class="text-muted small">{{ $members->total() }} kemunculan observation; klik ID kandidat pada tabel di atas untuk berpindah.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Observation</th><th>Halaman : Posisi</th><th>Raw ID</th><th>Kode sarana</th><th>Nama PKM</th><th>Master saat build</th><th>Mapping</th><th>Payload</th></tr></thead>
                        <tbody>
                        @forelse($members as $member)
                            <tr>
                                <td>{{ $member->observation_id }}</td>
                                <td>{{ $member->page }} : {{ $member->row_position }}</td>
                                <td>{{ $member->raw_id }}</td>
                                <td>{{ $member->kode_sarana }}</td>
                                <td>{{ $member->nama_pkm }}</td>
                                <td>{{ $member->kodeMasterFaskes ?? '—' }}</td>
                                <td>{{ $member->mapping_status }}</td>
                                <td><a target="_blank" rel="noopener noreferrer" href="{{ route('newlplpo.bekasi.quality.raw', ['run' => $run->id, 'issue' => $issue->id, 'member' => $member->id]) }}">Lihat JSON</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="8">Tidak ada observation.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @include('newlplpo.bekasi.quality.pagination', ['paginator' => $members])
            </div>
        </div>
    @else
        <div class="alert alert-warning">
            Kandidat target tidak tersedia. Berikut bukti yang disimpan pada temuan pembanding, bukan transaksi aktif.
            <details class="mt-2">
                <summary>Detail bukti</summary>
                <pre class="bq-json">{{ json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            </details>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-5">
            <div class="card bq-card h-100">
                <div class="card-body">
                    <h5>Catat hasil pemeriksaan</h5>
                    @if($run->status === 'CANDIDATE' && $run->reporting_status === 'NOT_APPROVED' && $issue->status === 'OPEN')
                        <form method="POST" action="{{ route('newlplpo.bekasi.quality.notes.store', ['run' => $run->id, 'issue' => $issue->id]) }}">
                            @csrf
                            <input type="hidden" name="request_token" value="{{ old('request_token', (string) \Illuminate\Support\Str::uuid()) }}">
                            <div class="mb-3">
                                <label class="form-label" for="note-type">Hasil sementara</label>
                                <select class="form-select" required name="note_type" id="note-type">
                                    <option value="">Pilih hasil pemeriksaan</option>
                                    @foreach($noteTypes as $key => $label)
                                        <option value="{{ $key }}" @selected(old('note_type') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="note">Catatan / bukti pemeriksaan</label>
                                <textarea required class="form-control" rows="5" minlength="5" maxlength="2000" name="note" id="note">{{ old('note') }}</textarea>
                            </div>
                            <button class="btn btn-primary" type="submit">Simpan catatan</button>
                            <p class="small text-muted mt-2 mb-0">Catatan tidak menyetujui kandidat, tidak menutup issue, dan tidak mengubah stok.</p>
                        </form>
                    @else
                        <p class="text-muted">Penambahan catatan tidak tersedia untuk status dataset/temuan ini.</p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card bq-card h-100">
                <div class="card-body">
                    <h5>Riwayat pemeriksaan ({{ $notes->total() }})</h5>
                    @forelse($notes as $entry)
                        <div class="bq-note">
                            <div class="d-flex justify-content-between flex-wrap gap-1">
                                <strong>{{ $noteTypes[$entry->note_type] ?? $entry->note_type }}</strong>
                                <span class="text-muted small">{{ $entry->created_at }}</span>
                            </div>
                            <p class="mb-1 bq-note-text">{{ $entry->note }}</p>
                            <div class="text-muted small">Reviewer: {{ $entry->reviewer_key }}</div>
                        </div>
                    @empty
                        <p class="text-muted">Belum ada catatan untuk issue ini.</p>
                    @endforelse
                    @include('newlplpo.bekasi.quality.pagination', ['paginator' => $notes])
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-quality-review.css') }}?v=1.0.2.3a">
@endpush
