@props(['paginator'])

@if ($paginator->hasPages())
    <nav {{ $attributes->merge(['class' => 'border-t border-line-200 px-5 py-4 sm:px-8']) }} aria-label="Pagination">
        {{ $paginator->onEachSide(1)->links('vendor.pagination.tailwind') }}
    </nav>
@endif
