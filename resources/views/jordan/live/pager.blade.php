@if($records instanceof \Illuminate\Pagination\LengthAwarePaginator && $records->hasPages())
    @php
        $savedTrips = $savedTrips ?? false;
        $current = $records->currentPage();
        $last = $records->lastPage();
        $start = max(1, min($current - 2, $last - 4));
        $end = min($last, $start + 4);
        $pages = $last <= 7 ? range(1, $last) : array_values(array_unique([1, ...range($start, $end), $last]));
    @endphp
    <nav @class(['actions pagination pagination--centered', 'trip-planner-saved__pagination' => $savedTrips])
         aria-label="{{ $savedTrips ? 'Saved trips pages' : 'Pagination' }}">
        @if($records->previousPageUrl())
            <a class="btn secondary" href="{{ $records->previousPageUrl() }}" rel="prev" @if($savedTrips) data-saved-trips-link @endif>Previous</a>
        @endif
        @foreach($pages as $index => $page)
            @if($index && $page > $pages[$index - 1] + 1)
                <span aria-hidden="true">…</span>
            @endif
            @if($page === $current)
                <span class="btn pagination__number" aria-current="page" aria-label="Page {{ $page }}" @if($savedTrips) data-saved-trips-status tabindex="-1" @endif>{{ $page }}</span>
            @else
                <a class="btn secondary pagination__number" href="{{ $records->url($page) }}" aria-label="Page {{ $page }}" @if($savedTrips) data-saved-trips-link @endif>{{ $page }}</a>
            @endif
        @endforeach
        @if($records->nextPageUrl())
            <a class="btn secondary" href="{{ $records->nextPageUrl() }}" rel="next" @if($savedTrips) data-saved-trips-link @endif>Next</a>
        @endif
    </nav>
@endif
