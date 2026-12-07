@if ($paginator->hasPages())
    <nav class="pagination-nav" aria-label="Навигация по страницам">
        <div class="muted">
            Показано {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} из {{ $paginator->total() }}
        </div>
        <ul class="pagination-list">
            @if ($paginator->onFirstPage())
                <li class="disabled"><span>Назад</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">Назад</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="disabled"><span>{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li class="active"><span>{{ $page }}</span></li>
                        @else
                            <li><a href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Вперёд</a></li>
            @else
                <li class="disabled"><span>Вперёд</span></li>
            @endif
        </ul>
    </nav>
@endif
