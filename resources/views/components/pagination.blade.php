@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3 px-5 py-3 border-t border-slate-100 text-sm" aria-label="Pagination">
        <div class="text-muted">
            {!! __('Showing :from–:to of :total', [
            'from' => '<span class="font-medium text-ink">'.(int) $paginator->firstItem().'</span>',
            'to' => '<span class="font-medium text-ink">'.(int) $paginator->lastItem().'</span>',
            'total' => '<span class="font-medium text-ink">'.number_format($paginator->total()).'</span>',
            ]) !!}
        </div>
        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="btn btn-sm btn-secondary opacity-50 cursor-default">{{ __('Previous') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="btn btn-sm btn-secondary">{{ __('Previous') }}</a>
            @endif
            @foreach ($elements as $element)
                @if (is_string($element))<span class="px-2 text-muted">{{ $element }}</span>@endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="btn btn-sm btn-primary">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="btn btn-sm btn-ghost">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="btn btn-sm btn-secondary">{{ __('Next') }}</a>
            @else
                <span class="btn btn-sm btn-secondary opacity-50 cursor-default">{{ __('Next') }}</span>
            @endif
        </div>
    </nav>
@elseif(method_exists($paginator, 'total') && $paginator->total() > 0)
    <div class="px-5 py-3 border-t border-slate-100 text-sm text-muted">{{ $paginator->total() === 1 ? __(':count row', ['count' => 1]) : __(':count rows', ['count' => number_format($paginator->total())]) }}</div>
@endif
