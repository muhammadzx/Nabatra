@if($records instanceof \Illuminate\Pagination\LengthAwarePaginator && $records->hasPages())
<nav class="actions pagination" aria-label="Pagination">
    @if($records->previousPageUrl())<a class="btn secondary" href="{{ $records->previousPageUrl() }}">Previous</a>@endif
    <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
    @if($records->nextPageUrl())<a class="btn secondary" href="{{ $records->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
