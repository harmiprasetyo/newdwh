{{-- Navigasi khusus LPLPO Bekasi. Include satu kali dari sidebar-bekasi.blade.php. --}}
@once
    @php
        $bekasiUser = auth()->user();
        $bekasiGroup = (int) ($bekasiUser?->groupid ?? 0);
        $bekasiIsAdmin = $bekasiGroup === 1;
        $bekasiCanReport = in_array($bekasiGroup, [1, 2, 3, 5], true);
        $bekasiRouter = app('router');

        // Gunakan aturan akses yang sama dengan middleware modul esensial.
        $bekasiCanManageEssential = $bekasiCanReport
            && $bekasiRouter->has('newlplpo.bekasi.stok-esensial.index')
            && class_exists(\App\Http\Middleware\BekasiEssentialDinkesOnly::class)
            && \App\Http\Middleware\BekasiEssentialDinkesOnly::allows($bekasiUser);

        // Format item: label, nama route, pola active, izin, parameter, fragment.
        // Tidak mengubah izin route/controller yang sudah ada.
        $bekasiGroups = [
            [
                'key' => 'data',
                'label' => 'Data LPLPO',
                'icon' => '📁',
                'items' => [
                    ['Data SIPO', 'newlplpo.bekasi.index',
                        ['newlplpo.bekasi.index'], $bekasiIsAdmin, [], ''],
                    ['Rekap Bulanan LPLPO', 'newlplpo.bekasi.dashboard.monthly',
                        ['newlplpo.bekasi.dashboard.monthly', 'newlplpo.bekasi.dashboard.monthly.*',
                            'newlplpo.bekasi.rekap.*'], $bekasiCanReport, [], ''],
                    ['Heatmap Obat Esensial', 'newlplpo.bekasi.heatmap.index',
                        ['newlplpo.bekasi.heatmap.*'], $bekasiCanReport, [], ''],
                ],
            ],
            [
                'key' => 'master',
                'label' => 'Master Data',
                'icon' => '🗂️',
                'items' => [
                    ['Master Obat Esensial', 'newlplpo.bekasi.stok-esensial.index',
                        ['newlplpo.bekasi.stok-esensial.*'], $bekasiCanManageEssential, [], ''],
                    ['Mapping Faskes', 'newlplpo.bekasi.monitoring.index',
                        ['newlplpo.bekasi.monitoring.*'], $bekasiIsAdmin, [], '#bm-mapping'],
                ],
            ],
            [
                'key' => 'audit',
                'label' => 'Monitoring dan Audit Data',
                'icon' => '📋',
                'items' => [
                    ['Cakupan Data dan Import', 'newlplpo.bekasi.dashboard.technical',
                        ['newlplpo.bekasi.dashboard.technical'], $bekasiIsAdmin, [], ''],
                    ['Audit Snapshot', 'newlplpo.bekasi.structure-audit.index',
                        ['newlplpo.bekasi.structure-audit.index'], $bekasiIsAdmin, ['tab' => 'snapshot'], ''],
                    ['Audit Efektif Data', 'newlplpo.bekasi.structure-audit.index',
                        ['newlplpo.bekasi.structure-audit.index'], $bekasiIsAdmin, ['tab' => 'effective'], ''],
                    ['Review Kualitas Data', 'newlplpo.bekasi.quality.index',
                        ['newlplpo.bekasi.quality.index', 'newlplpo.bekasi.quality.show'], $bekasiIsAdmin, [], ''],
                    ['Variasi Permintaan', 'newlplpo.bekasi.quality.request-variants',
                        ['newlplpo.bekasi.quality.request-variants'], $bekasiIsAdmin, [], ''],
                    ['Keputusan Permintaan', 'newlplpo.bekasi.quality.request-decisions.index',
                        ['newlplpo.bekasi.quality.request-decisions.*'], $bekasiIsAdmin, [], ''],
                    ['Audit Duplikasi Data', 'newlplpo.bekasi.quality.alias-duplicates.index',
                        ['newlplpo.bekasi.quality.alias-duplicates.*'], $bekasiIsAdmin, [], ''],
                ],
            ],
        ];

        $bekasiDashboardRoute = 'newlplpo.bekasi.dashboard.index';
        $bekasiDashboardActive = request()->routeIs($bekasiDashboardRoute);

        // Audit Snapshot dan Audit Efektif berbagi route, berbeda query tab.
        $bekasiItemActive = static function (array $item): bool {
            return request()->routeIs(...$item[2])
                && (!isset($item[4]['tab'])
                    || request()->query('tab', 'snapshot') === $item[4]['tab']);
        };
    @endphp

    @if($bekasiCanReport)
        <link rel="stylesheet" href="{{ asset('css/newlplpo/bekasi-sidebar-grouped.css') }}?v=1.0.6.1">

        <nav class="bks-nav" aria-label="Navigasi LPLPO Bekasi">
            @if($bekasiRouter->has($bekasiDashboardRoute))
                <a href="{{ route($bekasiDashboardRoute) }}"
                   class="bks-link bks-main-link {{ $bekasiDashboardActive ? 'active' : '' }}"
                   @if($bekasiDashboardActive) aria-current="page" @endif>
                    <span class="bks-icon" aria-hidden="true">📊</span>
                    <span>Dashboard LPLPO</span>
                </a>
            @endif

            @foreach($bekasiGroups as $bekasiSection)
                @php
                    $bekasiVisibleItems = array_filter(
                        $bekasiSection['items'],
                        static fn (array $item): bool => $item[3] && $bekasiRouter->has($item[1])
                    );

                    $bekasiSectionActive = count(array_filter($bekasiVisibleItems, $bekasiItemActive)) > 0;
                    $bekasiSectionOpen = $bekasiSectionActive
                        || ($bekasiDashboardActive && $bekasiSection['key'] === 'data');
                @endphp

                @if($bekasiVisibleItems)
                    <details class="bks-group {{ $bekasiSectionActive ? 'bks-group-active' : '' }}"
                             @if($bekasiSectionOpen) open @endif>
                        <summary class="bks-group-toggle">
                            <span class="bks-icon" aria-hidden="true">{{ $bekasiSection['icon'] }}</span>
                            <span class="bks-group-label">{{ $bekasiSection['label'] }}</span>
                            <span class="bks-chevron" aria-hidden="true"></span>
                        </summary>

                        <div class="bks-children">
                            @foreach($bekasiVisibleItems as $bekasiItem)
                                @php
                                    $bekasiActive = $bekasiItemActive($bekasiItem);
                                @endphp
                                <a href="{{ route($bekasiItem[1], $bekasiItem[4]) . $bekasiItem[5] }}"
                                   class="bks-link bks-child-link {{ $bekasiActive ? 'active' : '' }}"
                                   @if($bekasiActive) aria-current="page" @endif>
                                    <span class="bks-child-marker" aria-hidden="true"></span>
                                    <span>{{ $bekasiItem[0] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </details>
                @endif
            @endforeach
        </nav>
    @endif
@endonce
