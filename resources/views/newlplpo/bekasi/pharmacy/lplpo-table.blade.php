@php
    $startNumber = $startNumber ?? 1;
    $simpleQualityLabels = $simpleQualityLabels ?? false;
    $fmt = fn($v) => \App\Services\NewLplpo\BekasiQuantityMath::format($v);
    $sourceList = ['RUTIN'=>'Rutin','PROGRAM'=>'Program','JKN'=>'JKN'];
    if ($source !== 'ALL') {
        $sourceList = array_intersect_key($sourceList, [$source => true]);
    }
    $columns = ['opening'=>'Stok Awal','received'=>'Penerimaan','available'=>'Persediaan','used'=>'Pemakaian','closing'=>'Sisa Stok*'];
@endphp
<div class="bph-table-scroll">
    <table class="table table-bordered table-sm align-middle bph-lplpo mb-0 {{ $source === 'ALL' ? '' : 'bph-lplpo-single' }}" data-bph-freeze-table>
        <thead>
            <tr>
                <th rowspan="2" class="bph-narrow" data-freeze-key="no">No</th>
                <th rowspan="2" data-freeze-key="kfa">Kode KFA</th>
                <th rowspan="2" class="bph-namecol" data-freeze-key="name">Nama Obat / BMHP</th>
                <th rowspan="2" data-freeze-key="unit">Satuan</th>
                @if($access['selected'] === '')<th rowspan="2" data-freeze-key="facility">Puskesmas</th>@endif
                @foreach($columns as $key=>$label)<th colspan="{{ count($sourceList) }}" class="bph-group-{{ $key }}">{{ $label }}</th>@endforeach
                <th rowspan="2">Stok Optimum</th>
                <th rowspan="2">Permintaan</th>
                <th rowspan="2">ED</th>
                <th rowspan="2">Sumber Laporan</th>
                <th rowspan="2">Status</th>
            </tr>
            <tr>
                @foreach($columns as $key=>$label)
                    @foreach($sourceList as $src=>$name)<th class="bph-group-{{ $key }}">{{ $name }}</th>@endforeach
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i=>$r)
                <tr class="{{ $r['preview'] ? '' : 'bph-review' }}">
                    <td class="text-center" data-freeze-key="no">{{ $startNumber + $loop->index }}</td>
                    <td class="text-nowrap" data-freeze-key="kfa">{{ $r['kode_kfa'] ?? '—' }}</td>
                    <td class="bph-namecol" data-freeze-key="name">{{ $r['nama_obat'] }}</td>
                    <td data-freeze-key="unit">{{ $r['satuan'] }}</td>
                    @if($access['selected'] === '')<td data-freeze-key="facility">{{ $r['nama_pkm'] }}</td>@endif
                    @foreach($columns as $key=>$label)
                        @foreach($sourceList as $src=>$name)
                            <td class="bph-num">{{ $fmt($r['values'][$src][$key]) }}</td>
                        @endforeach
                    @endforeach
                    <td class="bph-num">{{ $fmt($r['stok_optimum']) }}</td>
                    <td class="bph-num">{{ $fmt($r['permintaan']) }}</td>
                    <td class="text-nowrap">{{ $r['expired_date'] ?? '—' }}</td>
                    <td>{{ $r['nomor_lplpo'] ?? '—' }}<div class="bph-subtle">{{ $r['tanggal'] ?? '' }}</div></td>
                    <td>
                        @if($simpleQualityLabels)
                            @if($r['preview'])
                                <span class="text-muted">Dapat dihitung</span>
                            @else
                                <span>Perlu verifikasi</span>
                            @endif
                        @elseif($r['preview'])
                            <span class="badge bg-secondary">PREVIEW</span>
                        @else
                            <span class="badge bg-warning text-dark">REVIEW</span>
                            <span class="bph-subtle d-block">{{ $r['reason'] }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ ($access['selected'] === '' ? 5 : 4) + 5 * count($sourceList) + 5 }}" class="text-center text-muted py-4">Tidak ada baris LPLPO sesuai filter.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
