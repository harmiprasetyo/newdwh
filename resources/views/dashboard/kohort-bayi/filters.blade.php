<form method="GET" action="{{ route('kohort-bayi') }}" class="row g-2 mb-3">
    <div class="col-auto"><label for="kb-year">Tahun kelahiran</label><input class="form-control" id="kb-year" name="tahun" type="number" min="1900" max="2100" value="{{ $year }}"></div>
    <div class="col-auto"><label for="kb-search">Nama bayi</label><input class="form-control" id="kb-search" name="q" maxlength="100" value="{{ request('q') }}"></div>
    <div class="col-auto align-self-end"><button class="btn btn-primary">Tampilkan</button></div>
</form>
@foreach($errors->all() as $error)<p class="text-danger">{{ $error }}</p>@endforeach
