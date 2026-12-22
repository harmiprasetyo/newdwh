<div class="table-responsive">
    <table class="table table-hover brd-table align-middle">
        <thead><tr><th>Tanggal</th><th>Puskesmas</th><th>Nomor LPLPO</th><th>Kode sarana</th><th>Obat/satuan</th><th>Kandidat</th><th>Preview</th><th>Ditahan</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td class="text-nowrap">{{ $r['tanggal'] }}</td>
                <td>{{ $r['nama_pkm'] }}<div class="brd-muted">{{ $r['master'] ?? 'Belum valid' }}</div></td>
                <td>{{ $r['nomor_lplpo'] }}</td>
                <td>{{ implode(' | ', $r['codes']) }}</td>
                <td class="brd-number">{{ $r['drug_count'] }}</td><td class="brd-number">{{ $r['candidates'] }}</td>
                <td class="brd-number">{{ $r['preview_items'] }}</td><td class="brd-number">{{ $r['withheld_items'] }}</td>
                <td><span class="badge {{ $r['status'] === 'PREVIEW_ONLY' ? 'bg-secondary' : 'bg-warning text-dark' }}">{{ $r['status'] }}</span></td>
                <td><a class="btn btn-outline-primary btn-sm" href="{{ route('newlplpo.bekasi.dashboard.technical', array_merge($baseFilters, ['tab' => 'items', 'report' => $r['key']])) }}">Detail item</a></td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada laporan dalam snapshot sesuai filter.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
