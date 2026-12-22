@if($paginator->hasPages())
<nav aria-label="Navigasi halaman" class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
    <span class="text-muted small">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
    <div class="d-flex gap-2">
        @if($paginator->previousPageUrl())
            <a class="btn btn-outline-secondary btn-sm" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>
        @endif
        @if($paginator->nextPageUrl())
            <a class="btn btn-outline-secondary btn-sm" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>
        @endif
    </div>
</nav>
@endif
