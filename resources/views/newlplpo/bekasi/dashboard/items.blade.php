@php
    $visibleFields = array_filter($quantityFields, function ($label, $field) use ($filters) {
        return $filters['source'] === 'ALL' || in_array($field, ['stok_optimum','permintaan'], true)
            || ($filters['source'] === 'RUTIN' && (str_ends_with($field, '_rutin') || $field === 'penerimaan_rutin_pkd'))
            || ($filters['source'] === 'PROGRAM' && str_ends_with($field, '_program'))
            || ($filters['source'] === 'JKN' && str_ends_with($field, '_jkn'));
    }, ARRAY_FILTER_USE_BOTH);
@endphp
<p class="brd-muted">Nilai per kandidat pada satu laporan/obat/satuan/ED. Sisa terhitung = stok awal + penerimaan − penggunaan, tanpa penyesuaian lainnya. NULL berbeda dari nol; tanda — berarti kuantitas ditahan. CSV memuat seluruh kolom sumber untuk filter item terpilih, bukan hanya halaman ini.</p>
<div class="table-responsive brd-qty-wrap">
    <table class="table table-bordered brd-table brd-qty-table align-middle mb-0">
        <thead>
            <tr><th class="brd-identity brd-item-col">Obat/BMHP · Satuan · Puskesmas</th><th>Laporan / tanggal</th><th>ED</th><th>Status item</th>
                @foreach($visibleFields as $field => $label)<th class="brd-number">{{ $label }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
        @forelse($rows as $r)
            <tr class="{{ $r['preview'] ? '' : 'brd-withheld' }}">
                <td class="brd-identity brd-item-col">
                    <strong>{{ $r['nama_obat'] }}</strong>
                    <div class="brd-muted">{{ $r['satuan'] }} · KFA {{ $r['kode_kfa'] ?? '—' }}</div>
                    {{ $r['nama_pkm'] }}
                    <div class="brd-muted">{{ $r['master'] ?? 'Mapping belum valid' }} · #{{ $r['item_id'] }}</div>
                </td>
                <td>{{ $r['nomor_lplpo'] }}<div class="brd-muted">{{ $r['tanggal'] }}</div></td>
                <td class="text-nowrap">{{ $r['expired_date'] ?? 'NULL' }}</td>
                <td>
                    @if($r['preview'])
                        <span class="badge bg-secondary">PREVIEW_ONLY</span>
                    @else
                        <span class="badge bg-warning text-dark">WITHHELD</span>
                        <div class="mt-1">@foreach($r['blockers'] as $reason)<span class="brd-flag">{{ $reason }}</span>@endforeach</div>
                        @if($r['issue_id'] && app('router')->has('newlplpo.bekasi.quality.show'))
                            <a class="small" href="{{ route('newlplpo.bekasi.quality.show', ['run' => $run->id, 'issue' => $r['issue_id']]) }}">Periksa kualitas</a>
                        @endif
                    @endif
                </td>
                @foreach($visibleFields as $field => $label)
                    <td class="brd-number">{{ $r['preview'] ? ($r['quantities'][$field] ?? 'NULL') : '—' }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ 4 + count($visibleFields) }}" class="text-center text-muted py-4">Tidak ada item sesuai filter.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
