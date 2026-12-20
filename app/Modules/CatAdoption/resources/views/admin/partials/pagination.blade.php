@if($page->hasPages())
    <div class="pagination-wrap">
        <span>Menampilkan {{ $page->firstItem() }}–{{ $page->lastItem() }} dari {{ $page->total() }} {{ $noun }}</span>
        <div class="pagination-links">
            @if($page->onFirstPage())
                <span class="page-btn disabled">Sebelumnya</span>
            @else
                <a href="{{ $page->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
            @endif
            @if($page->hasMorePages())
                <a href="{{ $page->nextPageUrl() }}" class="page-btn">Berikutnya</a>
            @else
                <span class="page-btn disabled">Berikutnya</span>
            @endif
        </div>
    </div>
@endif
