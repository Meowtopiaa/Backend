@if($paginator->total() > 0)
    @php
        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();
        $windowStart = max(1, $currentPage - 2);
        $windowEnd = min($lastPage, $currentPage + 2);
    @endphp
    <div class="pagination-bar">
        <div class="pagination-info">
            Menampilkan <strong>{{ $paginator->firstItem() }}&ndash;{{ $paginator->lastItem() }}</strong> dari <strong>{{ $paginator->total() }}</strong> {{ $itemLabel ?? 'data' }}
        </div>
        @if($paginator->hasPages())
            <div class="pagination-links">
                <a href="{{ $paginator->previousPageUrl() ?? '#' }}" class="page-btn {{ $paginator->onFirstPage() ? 'disabled' : '' }}">&larr; Sebelumnya</a>

                @if($windowStart > 1)
                    <a href="{{ $paginator->url(1) }}" class="page-btn {{ $currentPage === 1 ? 'active' : '' }}">1</a>
                    @if($windowStart > 2)
                        <span class="page-btn disabled" aria-hidden="true">&hellip;</span>
                    @endif
                @endif

                @for($page = $windowStart; $page <= $windowEnd; $page++)
                    <a href="{{ $paginator->url($page) }}" class="page-btn {{ $currentPage === $page ? 'active' : '' }}">{{ $page }}</a>
                @endfor

                @if($windowEnd < $lastPage)
                    @if($windowEnd < $lastPage - 1)
                        <span class="page-btn disabled" aria-hidden="true">&hellip;</span>
                    @endif
                    <a href="{{ $paginator->url($lastPage) }}" class="page-btn {{ $currentPage === $lastPage ? 'active' : '' }}">{{ $lastPage }}</a>
                @endif

                <a href="{{ $paginator->nextPageUrl() ?? '#' }}" class="page-btn {{ !$paginator->hasMorePages() ? 'disabled' : '' }}">Berikutnya &rarr;</a>
            </div>
        @endif
    </div>
@endif
