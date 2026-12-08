<form id="ki-filters" method="GET" action="{{ route('kohort-ibu') }}" class="row g-2 mb-3">
    @foreach(['province_code'=>'Provinsi','city_code'=>'Kabupaten/Kota','district_code'=>'Kecamatan','village_code'=>'Desa/Kelurahan'] as $key => $label)
        <div class="col-12 col-sm-6 col-xl-3">
            <label for="ki-{{ $key }}" class="form-label">{{ $label }}</label>
            <select id="ki-{{ $key }}" name="{{ $key }}" class="form-select" data-region
                @disabled($key !== 'province_code' && $regionOptions[$key]->isEmpty())>
                <option value="">Semua {{ $label }}</option>
                @foreach($regionOptions[$key] as $option)
                    <option value="{{ $option->code }}" @selected(($region[$key] ?? '') === (string) $option->code)>{{ $option->name }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    <div class="col-12 col-sm-3"><label for="ki-year" class="form-label">Tahun</label><input class="form-control" id="ki-year" name="tahun" type="number" min="2020" max="2100" value="{{ $year }}"></div>
    <div class="col-12 col-sm-5"><label for="ki-search" class="form-label">Nama ibu</label><input class="form-control" id="ki-search" name="q" maxlength="100" value="{{ request('q') }}"></div>
    <div class="col-auto align-self-end"><button class="btn btn-primary">Tampilkan</button></div>
    <div class="col-auto align-self-end"><a class="btn btn-outline-secondary" href="{{ route('kohort-ibu', ['tahun'=>$year]) }}">Reset</a></div>
</form>
<p class="small text-muted">Wilayah berdasarkan domisili pasien FHIR. Pilih wilayah induk untuk memuat pilihan berikutnya.</p>
@foreach($errors->all() as $error)<p class="text-danger">{{ $error }}</p>@endforeach
