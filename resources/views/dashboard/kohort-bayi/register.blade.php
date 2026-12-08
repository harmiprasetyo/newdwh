@php
    $identity = ['no'=>'No','nik'=>'NIK','name'=>'Nama Bayi','dob'=>'Tanggal Lahir','sex'=>'L/P','parents'=>'Nama Ibu / Nama Ayah','address'=>'Alamat RT/RW, no telp','book'=>'Punya Buku KIA','birth_size'=>'Berat lahir (gram)/Panjang lahir (cm)'];
    $neonatal = ['birth'=>'Saat lahir sd 5 jam','kn1'=>'Pertama 6 sd 48 jam','kn2'=>'Kedua hari ke 3 sd 7','kn3'=>'Ketiga hari ke 8 sd 28'];
    $months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agust','Sept','Oct','Nov','Des'];
    $monthly = [];
    foreach ([0,1] as $offset) foreach ($months as $index=>$month) $monthly['m'.$offset.'_'.($index+1)] = $month;
    $tail = ['vit_a'=>'Vitamin A'] + config('kohort_bayi.vaccine_columns') + ['death'=>'Kematian'];
    $columns = $identity + $neonatal + $monthly + $tail;
    $frozen = ['no','nik','name'];
@endphp
<div class="kb-scroll" tabindex="0" aria-label="Register Kohort Bayi, geser tabel">
<table id="kohortBayiTable" class="table table-bordered table-sm kb-table">
    @include('dashboard.kohort-bayi.header')
    <tbody>
    @forelse($rows as $row)
        <tr>
        @foreach($columns as $key=>$label)
            <td data-column="{{ $key }}" class="{{ in_array($key,$frozen,true) ? 'kb-frozen' : '' }}">{{ $key === 'no' ? $patients->firstItem()+$loop->parent->index : (($row[$key] ?? '') !== '' ? $row[$key] : '—') }}</td>
        @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) }}" class="text-center py-4">Tidak ada kandidat bayi.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
