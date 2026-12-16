@php
    $mode = $week ? 'week' : 'month';
    $link = fn($date,$view) => route('provider',['calendar','date'=>$date,'view'=>$view]);
    $previous = $week ? $selected->subWeek() : $selected->subMonthNoOverflow();
    $next = $week ? $selected->addWeek() : $selected->addMonthNoOverflow();
    $label = fn($b) => $b->resource?->resource_number
        ? ucfirst($b->resource->resource_type).' '.$b->resource->resource_number
        : ($b->resource_name ?: $b->resource?->name ?: $b->service_name ?: $b->booking_number);
    $statuses = collect(['confirmed','pending','cancelled'])->merge($records->pluck('status'))->unique();
@endphp
<section class="provider-services-page booking-cal">
    <div class="provider-services__heading">
        <div><h1>Booking Calendar</h1><p>View your scheduled bookings.</p></div>
        <a class="btn secondary" href="{{ $link(today()->toDateString(),$mode) }}">Today</a>
    </div>
    <div class="cal-layout">
        <section class="provider-services__list cal-board">
            <div class="cal-bar">
                <div>
                    <a aria-label="Previous {{ $mode }}" href="{{ $link($previous->toDateString(),$mode) }}">‹</a>
                    <h2>{{ $week ? $first->format('M j').' – '.$last->format('M j, Y') : $selected->format('F Y') }}</h2>
                    <a aria-label="Next {{ $mode }}" href="{{ $link($next->toDateString(),$mode) }}">›</a>
                </div>
                <div>
                    @foreach(['month','week'] as $viewMode)
                        <a data-mode="{{ $viewMode }}" href="{{ $link($selected->toDateString(),$viewMode) }}" @if($mode===$viewMode) aria-current="page" @endif>{{ ucfirst($viewMode) }}</a>
                    @endforeach
                </div>
            </div>
            <div class="cal-grid">
                @foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $name)
                    <span>{{ $name }}</span>
                @endforeach
                @foreach($days as $date=>$items)
                    @php($day = $first->addDays($loop->index))
                    <button type="button" data-date="{{ $date }}" data-title="{{ $day->format('F j, Y') }}"
                        aria-label="{{ $day->format('l, F j, Y') }}, {{ $items->count() }} {{ Str::plural("booking", $items->count()) }}"
                        aria-pressed="{{ $selected->isSameDay($day) ? 'true' : 'false' }}"
                        @class(['cal-day','outside'=>!$week && !$day->isSameMonth($selected),'today'=>$day->isToday()])>
                        <span>{{ $day->day }}</span>
                        @foreach($items->take($week ? 5 : 2) as $booking)
                            <span class="cal-chip" data-status="{{ $booking->status }}" title="{{ $label($booking) }}">{{ $label($booking) }}</span>
                        @endforeach
                        @if($items->count()>($week ? 5 : 2))<small>+{{ $items->count()-($week ? 5 : 2) }}</small>@endif
                    </button>
                @endforeach
            </div>
            <div class="cal-key">
                @foreach($statuses as $status)<span data-status="{{ $status }}">{{ ucfirst($status) }}</span>@endforeach
            </div>
        </section>
        <section class="provider-services__list cal-agenda" aria-live="polite">
            <div class="cal-bar"><h2>{{ $selected->format('F j, Y') }}</h2><span data-count></span></div>
            @foreach($records as $booking)
                <a class="cal-entry" href="{{ route('checkout',$booking) }}" data-status="{{ $booking->status }}"
                   data-start="{{ $booking->start_at->toDateString() }}" data-end="{{ $booking->end_at?->copy()->subSecond()->toDateString() }}"
                   @if(!$days[$selected->toDateString()]->contains($booking)) hidden @endif>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        @if($booking->resource?->resource_type === 'room')
                            <path d="M2 20V6m0 11h20v3M2 13h20v4M5 13V9h5v4m2 0V9h8v4"/>
                        @elseif($booking->resource?->resource_type === 'tent')
                            <path d="M10 3l11 17H3L14 3M9 20l3-6 3 6"/>
                        @else
                            <path d="M3 5h18v16H3zM7 2v6m10-6v6M3 10h18m-13 5 3 3 5-5"/>
                        @endif
                    </svg>
                    <span><strong>{{ $label($booking) }}</strong>
                        <small>{{ $booking->user?->first_name }} {{ $booking->user?->last_name }}</small>
                        <small>{{ $booking->start_at->format('M j, H:i') }}@if($booking->end_at) – {{ $booking->end_at->format($booking->start_at->isSameDay($booking->end_at) ? 'H:i' : 'M j, H:i') }}@endif</small>
                        <em>{{ ucfirst($booking->status) }}</em>
                    </span>
                    <span aria-hidden="true">›</span>
                </a>
            @endforeach
            <p data-no-bookings @if($days[$selected->toDateString()]->isNotEmpty()) hidden @endif>No bookings for this day.</p>
        </section>
    </div>
</section>
@push('scripts')
<script>
(() => {
    const root = document.querySelector('.booking-cal');
    const buttons = root.querySelectorAll('.cal-day');
    const agenda = root.querySelector('.cal-agenda');
    function selectDay(button) {
        const date = button.dataset.date;
        buttons.forEach(day => day.setAttribute('aria-pressed', String(day === button)));
        agenda.querySelector('h2').textContent = button.dataset.title;
        let count = 0;
        agenda.querySelectorAll('.cal-entry').forEach(row => {
            row.hidden = !(row.dataset.start === date || (row.dataset.start < date && row.dataset.end >= date));
            if (!row.hidden) count++;
        });
        agenda.querySelector('[data-count]').textContent = count + (count === 1 ? ' booking' : ' bookings');
        agenda.querySelector('[data-no-bookings]').hidden = count > 0;
        root.querySelectorAll('[data-mode]').forEach(link => {
            const url = new URL(link.href);
            url.searchParams.set('date',date);
            link.href = url.href;
        });
    }
    buttons.forEach(button => button.onclick = () => selectDay(button));
    selectDay(root.querySelector('[aria-pressed=true]'));
})();
</script>
@endpush
