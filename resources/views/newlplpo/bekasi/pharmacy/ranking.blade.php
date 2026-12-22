<div class="card bph-panel h-100">
    <div class="card-body">
        <h5 class="bph-panel-title">{{ $heading }}</h5>
        <div class="bph-subtle mb-3">{{ $subtitle }} · {{ $unit ?? '—' }}</div>
        @php
            // Only the graphical bar width uses floating point, never the numeric total.
            $max = max([1.0, ...array_map(fn($d)=>(float)$d['values'][$metric], $ranking)]);
        @endphp
        @forelse($ranking as $i=>$d)
            <div class="bph-ranking-row">
                <div class="bph-ranking-label">
                    <span class="bph-rank">{{ $i+1 }}</span>
                    <div>
                        <span class="bph-drug">{{ $d['name'] }}</span>
                        <div class="bph-subtle">{{ $d['known'][$metric] }}/{{ $d['total_rows'] }} baris bernilai</div>
                    </div>
                    <strong class="bph-value">{{ \App\Services\NewLplpo\BekasiQuantityMath::format($d['values'][$metric]) }}</strong>
                </div>
                <div class="bph-track"><div class="bph-bar {{ $tone }}" data-width="{{ min(100, max(0, 100 * (float)$d['values'][$metric] / $max)) }}"></div></div>
            </div>
        @empty
            <div class="bph-empty">Belum ada nilai positif yang memenuhi kriteria pada pilihan ini.</div>
        @endforelse
    </div>
</div>
