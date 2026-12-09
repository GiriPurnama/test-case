@if ($paginator->hasPages())
    <div class="pagination-wrap">
        <div class="pagination-info">
            Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ number_format($paginator->total(), 0, ',', '.') }} data
        </div>
        <div class="pagination">
            @if ($paginator->onFirstPage())
                <span class="page-link disabled">‹</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="page-link" rel="prev">‹</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="page-link disabled">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="page-link active">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="page-link">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="page-link" rel="next">›</a>
            @else
                <span class="page-link disabled">›</span>
            @endif
        </div>
    </div>
@endif
