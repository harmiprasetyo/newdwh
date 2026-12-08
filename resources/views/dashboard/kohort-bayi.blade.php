@extends('layouts.dashboard.maindash')
@section('title', 'Kohort Bayi')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard/kohort-bayi.css') }}?v=021">
@endpush
@section('content')
<section id="kohort-bayi" data-version="0.2.1">
    <h3>Register Kohort Bayi</h3>
    <p class="text-muted">Kohort kelahiran {{ $year }} • pelayanan {{ $year }}–{{ $year+1 }}</p>
    @include('dashboard.kohort-bayi.filters')

    <p>{{ $patients->total() }} kandidat bayi • {{ count($rows) }} pada halaman ini</p>
    @include('dashboard.kohort-bayi.register')
    <div class="mt-3 kb-pagination">{{ $patients->links('pagination::bootstrap-5') }}</div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/dashboard/kohort-bayi.js') }}?v=021" defer></script>
@endpush
