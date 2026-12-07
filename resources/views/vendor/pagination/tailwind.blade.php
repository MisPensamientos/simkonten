@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-between">
        <div class="flex flex-1 justify-between sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="inline-flex cursor-default items-center px-4 py-2 text-sm font-medium text-muted-400">
                    {!! __('pagination.previous') !!}
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex items-center px-4 py-2 text-sm font-medium text-navy-900 hover:text-primary-700">
                    {!! __('pagination.previous') !!}
                </a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="ml-3 inline-flex items-center px-4 py-2 text-sm font-medium text-navy-900 hover:text-primary-700">
                    {!! __('pagination.next') !!}
                </a>
            @else
                <span class="ml-3 inline-flex cursor-default items-center px-4 py-2 text-sm font-medium text-muted-400">
                    {!! __('pagination.next') !!}
                </span>
            @endif
        </div>

        <div class="hidden flex-1 items-center justify-between sm:flex">
            <div>
                <p class="text-sm text-soft-500">
                    {!! __('Menampilkan') !!}
                    <span class="font-medium text-navy-900">{{ $paginator->firstItem() }}</span>
                    {!! __('-') !!}
                    <span class="font-medium text-navy-900">{{ $paginator->lastItem() }}</span>
                    {!! __('dari') !!}
                    <span class="font-medium text-navy-900">{{ $paginator->total() }}</span>
                    {!! __('hasil') !!}
                </p>
            </div>

            <div>
                <div class="inline-flex items-center gap-2">
                    {{-- Previous --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" class="inline-flex cursor-default items-center gap-1 px-3 py-2 text-sm font-medium text-muted-400" aria-label="{{ __('pagination.previous') }}">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
                            Sebelumnya
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium text-navy-900 transition hover:text-primary-700" aria-label="{{ __('pagination.previous') }}">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
                            Sebelumnya
                        </a>
                    @endif

                    {{-- Page numbers --}}
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span aria-disabled="true" class="inline-flex h-9 w-9 items-center justify-center text-sm text-muted-400">{{ $element }}</span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page" class="inline-flex h-9 w-9 items-center justify-center rounded-control bg-primary-700 text-sm font-semibold text-white">{{ $page }}</span>
                                @else
                                    <a href="{{ $url }}" class="inline-flex h-9 w-9 items-center justify-center rounded-control text-sm font-medium text-navy-900 transition hover:bg-canvas-100" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next --}}
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center gap-1 px-3 py-2 text-sm font-medium text-navy-900 transition hover:text-primary-700" aria-label="{{ __('pagination.next') }}">
                            Berikutnya
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </a>
                    @else
                        <span aria-disabled="true" class="inline-flex cursor-default items-center gap-1 px-3 py-2 text-sm font-medium text-muted-400" aria-label="{{ __('pagination.next') }}">
                            Berikutnya
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </nav>
@endif
