@php
    $isMonthly = $isMonthly ?? false;
    $filterRoute = $isMonthly ? 'newlplpo.bekasi.dashboard.monthly' : 'newlplpo.bekasi.dashboard.index';
@endphp
<div class="bph-filter card mb-3">
    <div class="card-body">
        <form action="{{ route($filterRoute) }}" method="GET" class="row g-3 align-items-end">
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="ph-month">Bulan laporan</label>
                <select name="month" id="ph-month" class="form-select">
                    @if($month && !isset($months[$month]))
                        <option value="{{ $month }}" selected>{{ $month }} (belum tersedia)</option>
                    @endif
                    @foreach($months as $key=>$m)
                        <option value="{{ $key }}" @selected($month === $key)>{{ \Carbon\Carbon::parse($key . '-01')->locale('id')->translatedFormat('F Y') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="ph-prov">Provinsi</label>
                <select name="province" id="ph-prov" class="form-select"><option value="32">Jawa Barat</option></select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label" for="ph-city">Kabupaten/Kota</label>
                <select name="city" id="ph-city" class="form-select"><option value="3275">Kota Bekasi</option></select>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label class="form-label" for="ph-faskes">Puskesmas</label>
                @if($access['locked'])
                    <input type="text" class="form-control" id="ph-faskes" value="{{ $access['label'] }}" readonly>
                    <input type="hidden" name="faskes" value="{{ $access['selected'] }}">
                @else
                    <select name="faskes" id="ph-faskes" class="form-select">
                        <option value="">Seluruh Puskesmas Kota Bekasi</option>
                        @foreach($access['masters'] as $m)
                            <option value="{{ $m->kodeFaskes }}" @selected($access['selected'] === (string) $m->kodeFaskes)>{{ $m->namaFaskes }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" type="submit">Tampilkan</button>
            </div>
        </form>
    </div>
</div>
