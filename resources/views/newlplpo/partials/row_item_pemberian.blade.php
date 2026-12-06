<tr class="pemberian-item" data-program="{{ $programName }}">

     <td class="text-center">
        {{ $no + 1 }}
    </td>

    <td>{{ $programName }}</td>

    <td>{{ $item->kode_obat }}</td>

    <td>{{ $item->nama_obat }}</td>

    <td>{{ $item->satuan }}</td>
    <td class="text-center">

    @if($item->obat_esensial === 'oe')

        <span class="badge bg-success">
            OE
        </span>

    @else

        <span class="badge bg-secondary">
            NOE
        </span>

    @endif

</td>

<td class="text-center">


    @if($item->obat_formularium_puskesmas === 'true')

        <span class="badge bg-primary">
            Ya
        </span>

    @else

        <span class="badge bg-secondary">
            Tidak
        </span>

    @endif

</td>

    <td class="text-end">{{ number_format($item->stok_awal_progam_pkd) }}</td>
    <td class="text-end">{{ number_format($item->stok_awal_jkn) }}</td>

    <td class="text-end">{{ number_format($item->penerimaan_program_pkd) }}</td>
    <td class="text-end">{{ number_format($item->penerimaan_jkn) }}</td>

    <td class="text-end">{{ number_format($item->persediaan_program_pkd) }}</td>
    <td class="text-end">{{ number_format($item->persediaan_jkn) }}</td>

    <td class="text-end">{{ number_format($item->pemakaian_program_pkd) }}</td>
    <td class="text-end">{{ number_format($item->pemakaian_jkn) }}</td>

    <td class="text-end">{{ number_format($item->item_expired_pkd) }}</td>
     <td class="text-end">{{ number_format($item->item_expired_jkn) }}</td>

    <td class="text-end">{{ number_format($item->stok_akhir_program_pkd) }}</td>
    <td class="text-end">{{ number_format($item->stok_akhir_jkn) }}</td>

    <td class="text-end">
        {{ number_format($item->stok_minimum) }}
    </td>

    <td class="text-end">
        {{ number_format($item->stok_optimum) }}
    </td>

    <td class="text-end fw-bold">
        {{ number_format($item->permintaan) }}
    </td>

    <td class="text-end pemberian-cell">
        @if(strtoupper((string) $report->report_status) === 'VERIFIED')
            <button type="button" class="pemberian-edit" data-url="{{ route('newlplpo.pemberian.item.update', $item->id) }}"
                data-value="{{ $item->pemberian_program_pkd }}" aria-label="Ubah pemberian {{ $item->nama_obat }}">
                {{ $item->pemberian_program_pkd === null ? '—' : number_format($item->pemberian_program_pkd) }}
            </button>
        @else
            {{ number_format($item->pemberian_program_pkd) }}
        @endif
    </td>
</tr>
