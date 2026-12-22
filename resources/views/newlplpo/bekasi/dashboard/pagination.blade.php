@if($rows->hasPages())
    <nav aria-label="Navigasi halaman" class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
        <span class="brd-muted">Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}</span>
        <div class="d-flex gap-2">
            @if($rows->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif
            @if($rows->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $rows->nextPageUrl() }}">Berikutnya</a>@endif
        </div>
    </nav>
@endif
