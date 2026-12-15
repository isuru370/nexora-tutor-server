@if ($paginator->hasPages())
    @php
        $link = 'inline-flex h-9 min-w-9 items-center justify-center rounded-xl px-3 text-sm font-semibold transition';
    @endphp
    <nav role="navigation" aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-navy-500">
            @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                Showing <span class="font-semibold text-navy-900">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }}</span>
                of <span class="font-semibold text-navy-900">{{ number_format($paginator->total()) }}</span>
            @else
                Page {{ $paginator->currentPage() }}
            @endif
        </p>
        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="{{ $link }} text-navy-100">‹ Prev</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} bg-white text-navy-700 ring-1 ring-navy-100 hover:ring-brand-300">‹ Prev</a>
            @endif

            @isset($elements)
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="{{ $link }} text-navy-500">…</span>
                    @endif
                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $link }} bg-navy-900 text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="{{ $link }} hidden bg-white text-navy-700 ring-1 ring-navy-100 hover:ring-brand-300 sm:inline-flex">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endisset

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} bg-white text-navy-700 ring-1 ring-navy-100 hover:ring-brand-300">Next ›</a>
            @else
                <span class="{{ $link }} text-navy-100">Next ›</span>
            @endif
        </div>
    </nav>
@endif
