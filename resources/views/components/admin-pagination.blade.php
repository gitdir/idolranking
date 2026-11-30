@props(['paginator', 'showSummary' => false])

@if ($paginator->hasPages() || $showSummary)
    @php
        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();
        $windowPage = min($currentPage, $lastPage);
        $pages = collect([1, $lastPage])
            ->merge(range(max(1, $windowPage - 2), min($lastPage, $windowPage + 2)))
            ->unique()->sort()->values();
        $previousPage = null;
    @endphp
    <footer class="admin-table-footer admin-pagination">
        <p>전체 {{ number_format($paginator->total()) }}건 중 {{ number_format($paginator->firstItem() ?? 0) }}–{{ number_format($paginator->lastItem() ?? 0) }}건 표시</p>
        @if ($paginator->hasPages())
            <nav aria-label="페이지 이동">
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true" aria-label="이전 페이지">&lsaquo;</span>
                @else
                    <a href="{{ $paginator->url(min($lastPage, $currentPage - 1)) }}" rel="prev" aria-label="이전 페이지">&lsaquo;</a>
                @endif
                @foreach ($pages as $page)
                    @if ($previousPage !== null && $page > $previousPage + 1)
                        <span class="admin-pagination-ellipsis" aria-hidden="true">&hellip;</span>
                    @endif
                    @if ($page === $currentPage)
                        <strong aria-current="page">{{ $page }}</strong>
                    @else
                        <a href="{{ $paginator->url($page) }}" aria-label="{{ $page }}페이지로 이동">{{ $page }}</a>
                    @endif
                    @php($previousPage = $page)
                @endforeach
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="다음 페이지">&rsaquo;</a>
                @else
                    <span aria-disabled="true" aria-label="다음 페이지">&rsaquo;</span>
                @endif
            </nav>
        @endif
    </footer>
@endif
