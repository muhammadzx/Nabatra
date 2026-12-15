@if($records instanceof \Illuminate\Pagination\LengthAwarePaginator && $records->hasPages())
<nav @class(['actions pagination', 'pagination--centered' => $centered ?? false]) aria-label="Pagination">
    @if($records->previousPageUrl())<a class="btn secondary" href="{{ $records->previousPageUrl() }}">Previous</a>@endif
    @if($centered ?? false)
        @foreach($records->getUrlRange(1, $records->lastPage()) as $page => $url)
            @if($page === $records->currentPage())
                <span class="btn pagination__number" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
            @else
                <a class="btn secondary pagination__number" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
            @endif
        @endforeach
    @else
        <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
    @endif
    @if($records->nextPageUrl())<a class="btn secondary" href="{{ $records->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
