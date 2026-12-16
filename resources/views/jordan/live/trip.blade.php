@extends('jordan.live.page', ['title' => $trip->title])
@section('body', 'inner tourism-theme trip-workspace-page')
@section('platform')
@php
    $editable = $trip->status !== 'booked';
    $days = (int) $trip->start_date->diffInDays($trip->end_date) + 1;
    $stopsByDay = $trip->items->groupBy('day_number');
    $plannedDays = collect(range(1, $days))->mapWithKeys(function ($day) use ($trip, $stopsByDay) {
        $items = $stopsByDay->get($day, collect())->sortBy(fn ($item) => $item->start_at?->format('H:i:s') ?? '99:99:99')->values();
        return [$day => ['date' => $trip->start_date->copy()->addDays($day - 1), 'items' => $items,
            'places' => $items->pluck('destination.name')->filter()->unique()]];
    });
    $bookable = $trip->items->whereNotNull('service_id');
    $payable = round((float) $bookable->sum('estimated_cost'), 3);
    $expenses = round((float) $trip->items->whereNull('service_id')->sum('estimated_cost'), 3);
    $estimate = round($payable + $expenses, 3);
    $budget = $trip->budget === null ? null : (float) $trip->budget;
    $difference = $budget !== null ? round($budget - $estimate, 3) : null;
    $ceiling = max($estimate, $budget ?? 0, .001);
    $usage = $budget > 0 ? (int) round($estimate / $budget * 100) : null;
    $budgetState = $difference < 0 ? 'exceeded' : ($usage >= 85 ? 'close' : 'remaining');
    $money = fn ($amount) => 'JOD '.number_format((float) $amount, 3);
@endphp
<div id="trip-workspace">
    <header class="trip-workspace-hero">
        <div class="trip-workspace-crumb"><a href="{{ route('planner') }}">My Trips</a><span aria-hidden="true">/</span><span>Itinerary</span></div>
        <div class="trip-workspace-title">
            <h1>{{ $trip->title }}</h1><span class="trip-workspace-status">{{ str($trip->status)->headline() }}</span>
        </div>
        <p>{{ $trip->start_date->format('d M Y') }} – {{ $trip->end_date->format('d M Y') }} · {{ $trip->travelers_count }} {{ Str::plural('traveler', $trip->travelers_count) }} · {{ $days }} {{ Str::plural('day', $days) }} · {{ $trip->items->pluck('destination_id')->filter()->unique()->count() }} {{ Str::plural('destination', $trip->items->pluck('destination_id')->filter()->unique()->count()) }}</p>
        <div class="actions">
            <a class="btn secondary" href="{{ route('planner') }}">← My Trips</a>
            @if($editable)<a class="btn secondary" href="#trip-settings" data-trip-settings>Edit trip details</a>@endif
        </div>
    </header>
    @if($editable)
        <details id="trip-settings" class="panel trip-workspace-settings" @if($errors->any()) open @endif>
            <summary>Trip details</summary>
            <form class="stack" method="POST" action="{{ route('planner.update', $trip) }}">
                @csrf @method('PATCH')
                @include('jordan.live.trip-fields')
                <div><button class="btn">Save trip details</button></div>
            </form>
        </details>
    @endif
    <div class="trip-workspace-grid">
        <nav class="trip-workspace-nav" aria-label="Itinerary navigation">
            <a href="#trip-overview" data-trip-view="overview"><strong>Trip overview</strong><small>{{ $days }} days · {{ $trip->items->count() }} items</small></a>
            @foreach($plannedDays as $day => $plan)
                <a href="#trip-day-{{ $day }}" data-trip-view="{{ $day }}">
                    <strong>Day {{ $day }}@if($plan['places']->isNotEmpty()) · {{ $plan['places']->join(', ') }}@endif</strong>
                    <small>{{ $plan['date']->format('d M') }} · {{ $plan['items']->count() }} {{ Str::plural('item', $plan['items']->count()) }}</small>
                </a>
            @endforeach
        </nav>

        <div class="trip-workspace-content" id="trip-overview">
            <p data-trip-feedback role="status" hidden></p>
            @foreach($plannedDays as $day => $plan)
                <section class="trip-workspace-day" id="trip-day-{{ $day }}" data-trip-day="{{ $day }}" aria-labelledby="day-heading-{{ $day }}">
                    <div class="trip-workspace-day__heading">
                        <div>
                            <p class="kicker"><time datetime="{{ $plan['date']->toDateString() }}">{{ $plan['date']->format('l, d F Y') }}</time></p>
                            <h2 id="day-heading-{{ $day }}">Day {{ $day }}</h2>
                            @if($plan['places']->isNotEmpty())<p>{{ $plan['places']->join(' · ') }}</p>@endif
                            <p class="muted">{{ $plan['items']->count() }} {{ Str::plural('item', $plan['items']->count()) }} · {{ $money($plan['items']->sum('estimated_cost')) }} estimated</p>
                        </div>
                        @if($editable)<a class="btn" href="#add-trip-stop" data-trip-picker-day="{{ $day }}">+ Add stop</a>@endif
                    </div>
                @if($trip->planning_type === 'ai' && $editable)
                    @php
                        $plannedTypes = $plan['items']->pluck('service.service_type')->filter();
                        $missing = collect([
                            'local guide' => ($trip->needs_guide || $trip->guide_with_vehicle) && ! $plannedTypes->contains('guide'),
                            'activity' => ! $plannedTypes->contains('activity'),
                            'restaurant' => ! $plannedTypes->contains('restaurant'),
                            'overnight stay' => $day < $days && $plannedTypes->intersect(['hotel', 'camp', 'guesthouse'])->isEmpty(),
                        ])->filter()->keys();
                    @endphp
                    @if($missing->isNotEmpty())
                        <p class="muted trip-plan-gap">No matching option was added for: {{ $missing->join(', ') }}. Use Add stop to explore other options.</p>
                    @endif
                @endif
                    @if($plan['items']->isEmpty())
                        <p class="empty">No stops planned for this day.</p>
                    @else
                        <div class="trip-region-grid">
                            @foreach($plan['items']->whereNotNull('destination_id')->groupBy('destination.governorate') as $governorate => $regionItems)
                                @include('jordan.live.trip-region')
                            @endforeach
                        </div>
                        @php($expenseItems = $plan['items']->whereNull('destination_id'))
                        @if($expenseItems->isNotEmpty())
                            <details class="trip-day-expenses">
                                <summary>Day expenses ({{ $expenseItems->count() }})</summary>
                                <ol class="trip-schedule">
                                    @foreach($expenseItems as $item)
                                        @include('jordan.live.trip-workspace-stop', ['dayItems' => $expenseItems])
                                    @endforeach
                                </ol>
                            </details>
                        @endif
                    @endif
                </section>
            @endforeach
        </div>

        <aside class="panel trip-workspace-budget" aria-labelledby="trip-budget-heading">
            <h2 id="trip-budget-heading">Trip budget</h2>
            <dl>
                <div><dt>Planned budget</dt><dd>{{ $budget === null ? 'Not set' : $money($budget) }}</dd></div>
                <div class="trip-budget-total"><dt>Estimated trip cost</dt><dd>{{ $money($estimate) }}</dd></div>
                <div><dt><i class="trip-budget-key trip-budget-key--services"></i>Payable through platform</dt><dd>{{ $money($payable) }}</dd></div>
                <div><dt><i class="trip-budget-key trip-budget-key--expenses"></i>Other estimated expenses</dt><dd>{{ $money($expenses) }}</dd></div>
            </dl>
            @if($budget !== null)
                <div class="trip-budget-meter trip-budget-meter--{{ $budgetState }}" aria-hidden="true">
                    <span style="width: {{ $payable / $ceiling * 100 }}%"></span><span style="width: {{ $expenses / $ceiling * 100 }}%"></span>
                </div>
                <p class="trip-budget-state trip-budget-state--{{ $budgetState }}">
                    {{ $difference < 0 ? 'Budget exceeded by' : 'Remaining budget' }} {{ $money(abs($difference)) }}
                    @if($usage !== null)<small>{{ number_format($usage) }}% of planned budget</small>@endif
                </p>
            @endif
            <p class="muted">{{ $bookable->count() }} bookable {{ Str::plural('service', $bookable->count()) }}. Other expenses are for planning only.</p>
            @if($availabilityIssues)
                <p class="trip-schedule-issue">{{ count($availabilityIssues) }} {{ count($availabilityIssues) === 1 ? 'service needs' : 'services need' }} attention before booking.</p>
            @elseif($editable && $bookable->isNotEmpty())
                <p class="muted">Availability is checked again at checkout.</p>
            @endif
            @if($editable)
                <a class="text-link" href="#trip-settings" data-trip-settings="budget">Edit budget</a>
                @if($bookable->isNotEmpty())
                    <a class="btn trip-workspace-book" href="{{ route('checkout.trip', $trip) }}">Review &amp; Book Trip</a>
                    @guest<p class="muted">Sign in to continue to booking.</p>@endguest
                @else
                    <p class="muted">Add a bookable service to review checkout.</p>
                @endif
            @endif
        </aside>
    </div>
</div>
@if($editable)
    @include('jordan.live.trip-picker')
@endif
@push('scripts')
    {{-- Match the import in trip-picker.js so the submit handler is registered once. --}}
    <script type="module" src="{{ asset('jordan/trip-workspace.js') }}"></script>
@endpush
@endsection
