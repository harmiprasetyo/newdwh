<div class="table-responsive">
    <table class="table table-hover brd-table align-middle">
        <thead><tr><th>Puskesmas / identitas sumber</th><th>Kode master</th><th>Laporan</th><th>Kandidat</th><th>Preview</th><th>Ditahan</th><th>Mapping review</th><th>Status cakupan</th><th>Aksi</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td>{{ $r['nama_pkm'] }} @if(!$r['catalog'])<div class="brd-muted">Identitas sumber belum valid di master kota</div>@endif</td>
                <td>{{ $r['master'] ?? '—' }}</td><td class="brd-number">{{ $r['reports'] }}</td><td class="brd-number">{{ $r['candidates'] }}</td>
                <td class="brd-number">{{ $r['preview_items'] }}</td><td class="brd-number">{{ $r['withheld_items'] }}</td><td class="brd-number">{{ $r['mapping_review'] }}</td>
                <td>
                    @if($r['status'] === 'NO_CAPTURED_REPORT')
                        <span class="badge bg-secondary">Tidak ada di snapshot</span>
                    @elseif($r['status'] === 'MAPPING_REVIEW')
                        <span class="badge bg-warning text-dark">Mapping review</span>
                    @else
                        <span class="badge bg-secondary">Captured</span>
                    @endif
                </td>
                <td>
                    @if($r['reports'] > 0)
                        @if($r['master'] === null || ($filters['faskes'] ?? '') === '__MAPPING_REVIEW__')
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['faskes' => '__MAPPING_REVIEW__', 'tab' => 'reports', 'q' => $r['nama_pkm']])) }}">Review laporan</a>
                        @else
                            <a class="btn btn-outline-primary btn-sm" href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['faskes' => $r['master'], 'tab' => 'reports'])) }}">Lihat LPLPO</a>
                        @endif
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada cakupan sesuai filter.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
