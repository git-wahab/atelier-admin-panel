@props(['paginator'])

@if ($paginator->hasPages())
    <nav class="mt-4" aria-label="Pagination">
        {{ $paginator->onEachSide(1)->withQueryString()->links() }}
    </nav>
@endif
