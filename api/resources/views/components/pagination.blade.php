@if ($paginator->hasPages())
    <nav class="pagination">
        <ul class="pagination__list">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <li class="pagination__nav pagination__nav--prev pagination__nav--disabled" aria-disabled="true"
                    aria-label="@lang('pagination.previous')">
                    <span class="pagination__link" aria-hidden="true">
                        <i class="fas fa-arrow-left"></i> Anterior
                    </span>
                </li>
            @else
                <li class="pagination__nav pagination__nav--prev">
                    <a class="pagination__link" href="{{ $paginator->previousPageUrl() }}" rel="prev"
                        aria-label="@lang('pagination.previous')">
                        <i class="fas fa-arrow-left"></i> Anterior
                    </a>
                </li>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($elements as $element)
                {{-- "Three Dots" Separator --}}
                @if (is_string($element))
                    <li class="disabled pagination__nav pagination__nav--dots" aria-disabled="true"><span
                            class="pagination__link pagination__link--page">{{ $element }}</span></li>
                @endif

                {{-- Array Of Links --}}
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="active pagination__nav pagination__nav--active" aria-current="page"><span
                                    class="pagination__link pagination__link--page">{{ $page }}</span></li>
                        @else
                            <li class="pagination__nav"><a class="pagination__link pagination__link--page"
                                    href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <li class="pagination__nav pagination__nav--next">
                    <a class="pagination__link" href="{{ $paginator->nextPageUrl() }}" rel="next"
                        aria-label="@lang('pagination.next')">
                        Próximo <i class="fas fa-arrow-right"></i>
                    </a>
                </li>
            @else
                <li class="pagination__nav pagination__nav--next pagination__nav--disabled" aria-disabled="true"
                    aria-label="@lang('pagination.next')">
                    <span class="pagination__link" aria-hidden="true">
                        Próximo <i class="fas fa-arrow-right"></i>
                    </span>
                </li>
            @endif
        </ul>
    </nav>
@endif
