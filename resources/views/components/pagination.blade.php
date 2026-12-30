@if($paginator->hasPages())
<nav class="pagination" aria-label="Halaman daftar"><span class="muted">{{ $paginator->firstItem() }}&ndash;{{ $paginator->lastItem() }} dari {{ $paginator->total() }}</span>
    <div class="actions">@if($paginator->onFirstPage())<span class="button disabled">Sebelumnya</span>@else<a class="button" href="{{ $paginator->previousPageUrl() }}">Sebelumnya</a>@endif<span>{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>@if($paginator->hasMorePages())<a class="button" href="{{ $paginator->nextPageUrl() }}">Berikutnya</a>@else<span class="button disabled">Berikutnya</span>@endif
    </div>
</nav>
@endif
