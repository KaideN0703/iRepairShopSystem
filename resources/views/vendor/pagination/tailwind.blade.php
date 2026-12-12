{{-- Shop paginator (shadcn Pagination), replacing Laravel's default Tailwind view for every ->links() call. --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="pager">
        <p class="pager-summary">
            @if ($paginator->firstItem())
                Showing <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> of <strong>{{ $paginator->total() }}</strong>
            @else
                Showing {{ $paginator->count() }} of <strong>{{ $paginator->total() }}</strong>
            @endif
        </p>

        <ul class="pager-list">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pager-link pager-step" aria-disabled="true">
                        <x-icon name="chevron-left" width="16" height="16" /><span>{{ __('Previous') }}</span>
                    </span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="pager-link pager-step">
                        <x-icon name="chevron-left" width="16" height="16" /><span>{{ __('Previous') }}</span>
                    </a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="pager-page"><span class="pager-ellipsis" aria-hidden="true">…</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="pager-page">
                            @if ($page == $paginator->currentPage())
                                <span class="pager-link is-active" aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="pager-link" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li class="pager-position">{{ __('Page :current of :last', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</li>

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="pager-link pager-step">
                        <span>{{ __('Next') }}</span><x-icon name="chevron-right" width="16" height="16" />
                    </a>
                @else
                    <span class="pager-link pager-step" aria-disabled="true">
                        <span>{{ __('Next') }}</span><x-icon name="chevron-right" width="16" height="16" />
                    </span>
                @endif
            </li>
        </ul>
    </nav>
@endif
