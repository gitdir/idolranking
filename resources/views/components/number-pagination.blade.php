@props(['paginator', 'sample' => false, 'window' => 2, 'label' => null])
@php
    $label = $label ?: __('ui.fan_post_pages');
@endphp

@if ($paginator->hasPages() || $sample)
    @if ($sample && !$paginator->hasPages())
        <nav class="number-pagination number-pagination--sample" aria-label="{{ __('ui.sample_fan_post_pagination') }}">
            <span class="number-pagination-arrow" role="link" aria-disabled="true" aria-label="{{ __('ui.first_page') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m9 5-5 5 5 5m7-10-5 5 5 5"/></svg></span>
            <span class="number-pagination-current" aria-current="page">1</span>
            <span>2</span>
            <span>3</span>
            <span class="number-pagination-sample-extra">4</span>
            <span class="number-pagination-sample-extra">5</span>
            <span class="number-pagination-ellipsis" aria-hidden="true">&hellip;</span>
            <span>12</span>
            <span class="number-pagination-arrow"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m4 5 5 5-5 5m7-10 5 5-5 5"/></svg></span>
        </nav>
    @else
    @php
        $windowStart = max(1, $paginator->currentPage() - $window);
        $windowEnd = min($paginator->lastPage(), $paginator->currentPage() + $window);
        $windowPages = $windowStart <= $windowEnd ? range($windowStart, $windowEnd) : [];
        $pages = collect([1, $paginator->lastPage()])
            ->merge($windowPages)
            ->unique()->sort()->values();
        $previousNumber = null;
    @endphp
    <nav class="number-pagination" aria-label="{{ $label }}">
        @if ($paginator->onFirstPage())
            <span class="number-pagination-arrow" role="link" aria-disabled="true" aria-label="{{ __('ui.first_page') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m9 5-5 5 5 5m7-10-5 5 5 5"/></svg></span>
        @else
            <a class="number-pagination-arrow" href="{{ $paginator->url(1) }}" rel="first" aria-label="{{ __('ui.first_page') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m9 5-5 5 5 5m7-10-5 5 5 5"/></svg></a>
        @endif

        @foreach ($pages as $page)
            @if ($previousNumber !== null && $page > $previousNumber + 1)
                <span class="number-pagination-ellipsis" aria-hidden="true">&hellip;</span>
            @endif
            @if ($page === $paginator->currentPage())
                <span class="number-pagination-current" aria-current="page">{{ $page }}</span>
            @else
                <a href="{{ $paginator->url($page) }}" aria-label="{{ __('ui.go_to_page', ['page' => $page]) }}">{{ $page }}</a>
            @endif
            @php($previousNumber = $page)
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="number-pagination-arrow" href="{{ $paginator->url($paginator->lastPage()) }}" rel="last" aria-label="{{ __('ui.last_page') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m4 5 5 5-5 5m7-10 5 5-5 5"/></svg></a>
        @else
            <span class="number-pagination-arrow" role="link" aria-disabled="true" aria-label="{{ __('ui.last_page') }}"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m4 5 5 5-5 5m7-10 5 5-5 5"/></svg></span>
        @endif
    </nav>
    @endif
@endif
