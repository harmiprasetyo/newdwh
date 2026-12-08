@extends('layouts.dashboard.maindash')
@section('title', 'Kohort Bayi')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard/kohort-bayi.css') }}?v=022">
@endpush
@section('content')
<section id="kohort-bayi" data-version="0.2.2">
    <h3>Register Kohort Bayi</h3>
    <p class="text-muted">Kohort kelahiran {{ $year }} • pelayanan {{ $year }}–{{ $year+1 }}</p>
    @include('dashboard.kohort-bayi.filters')
    <div class="alert alert-warning">Prototipe FHIR. — berarti data belum tersedia atau belum dipetakan. Kunjungan berdasarkan waktu adalah kandidat, bukan verifikasi pelayanan KN. IDL berdasarkan template, bukan indikator resmi tervalidasi.</div>
    <p>{{ $patients->total() }} kandidat bayi • {{ count($rows) }} pada halaman ini</p>
    @include('dashboard.kohort-bayi.register')
    <div class="mt-3 kb-pagination">{{ $patients->links('pagination::bootstrap-5') }}</div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/dashboard/kohort-bayi.js') }}?v=022" defer></script>
@endpush
