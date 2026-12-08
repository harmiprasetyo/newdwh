<thead>
    <tr class="kb-header-main">
        @foreach($identity as $key=>$label)
            <th rowspan="3" scope="col" data-column="{{ $key }}" class="{{ in_array($key,$frozen,true) ? 'kb-frozen' : '' }}">{{ $label }}</th>
        @endforeach
        <th colspan="4" scope="colgroup">Pelayanan Kesehatan Neonatal</th>
        <th colspan="24" scope="colgroup">Pelayanan Kesehatan Bayi</th>
        @foreach($tail as $key=>$label)
            <th rowspan="3" scope="col" data-column="{{ $key }}">{{ $label }}</th>
        @endforeach
    </tr>
    <tr class="kb-header-sub">
        <th rowspan="2" scope="col" data-column="birth">{{ $neonatal['birth'] }}</th>
        <th colspan="3" scope="colgroup">Kunjungan neonatal</th>
        <th colspan="12" scope="colgroup">Tahun {{ $year }}</th>
        <th colspan="12" scope="colgroup">Tahun {{ $year+1 }}</th>
    </tr>
    <tr class="kb-header-detail">
        @foreach(array_slice($neonatal,1,true)+$monthly as $key=>$label)
            <th scope="col" data-column="{{ $key }}">{{ $label }}</th>
        @endforeach
    </tr>
</thead>
