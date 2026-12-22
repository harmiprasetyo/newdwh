{{-- Full replacement for the original standalone Bekasi sidebar.
     Use exactly one include; do not append to the old menu. --}}
<h4 class="text-center mt-3">LPLPO BEKASI</h4>

<hr>

@include('newlplpo.bekasi.dashboard.sidebar-menu')

<hr>

{{-- Keep the logout route and method used by your active layout. --}}
<a href="{{ route('logout') }}">
    🚪 Logout
</a>
