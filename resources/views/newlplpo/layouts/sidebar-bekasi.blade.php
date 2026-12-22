@php
    $user = Auth::user();
@endphp


<h4 class="text-center mt-3">
    LPLPO BEKASI
</h4>

<hr>

@include('newlplpo.bekasi.dashboard.sidebar-menu')

<hr>


{{-- ==========================================================
     LOGOUT
========================================================== --}}

<a href="{{ route('logout') }}">
    🚪 Logout
</a>
