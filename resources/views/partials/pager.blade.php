@if ($paginator->hasPages())
    <nav class="pager" aria-label="Paginación">
        <span class="num">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }} · {{ $paginator->total() }} registros</span>
        <span style="display:flex;gap:.5rem">
            <a class="btn btn-ghost {{ $paginator->onFirstPage() ? 'off' : '' }}" href="{{ $paginator->previousPageUrl() ?? '#' }}" rel="prev">Anterior</a>
            <a class="btn btn-ghost {{ $paginator->hasMorePages() ? '' : 'off' }}" href="{{ $paginator->nextPageUrl() ?? '#' }}" rel="next">Siguiente</a>
        </span>
    </nav>
@endif
