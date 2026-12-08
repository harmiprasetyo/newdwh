
<!-- SIDEBAR -->
<div class="sidebar">
    <h4>Menu</h4>
    <a href="/homepage">🏠 Beranda</a>
    <a href="/dashboard" class="active">📊 Dashboard</a>
    <a href="/dashboard/realtime">📊 Realtime Monitoring</a>

    @if(auth()->check() && (int) auth()->user()->groupid === 1)

    <a href="{{ route('kohort-ibu') }}"
       class="{{ request()->routeIs('kohort-ibu') ? 'active' : '' }}">

        📋 Kohort Ibu

    </a>

     <a href="{{ route('kohort-bayi') }}"
       class="{{ request()->routeIs('kohort-bayi') ? 'active' : '' }}">

        📋 Kohort Bayi

    </a>

@endif

    <a href="/logout">🚪 Logout</a>
</div>
