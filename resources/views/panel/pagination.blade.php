@if ($paginator->hasPages())
<nav class="pagination">
    @if (! $paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}">‹ Poprzednia</a>@endif
    <span>Strona {{ $paginator->currentPage() }} z {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Następna ›</a>@endif
</nav>
@endif
