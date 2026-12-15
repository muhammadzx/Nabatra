@extends('jordan.live.page', ['title' => $mode === 'marketplace' ? 'Experiences' : 'Destinations'])
@if($mode === 'destinations')
    @section('body', 'inner tourism-theme destinations-page')
@elseif(!isset($tripSelection))
    @section('body', 'inner tourism-theme services-listing')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/services-listing.css') }}">
    @endpush
    @push('scripts')
        <script type="module" src="{{ asset('jordan/services-listing.js') }}"></script>
    @endpush
@endif
@section('platform')
@php($market = $mode === 'marketplace')
@php($servicesListing = $market && !isset($tripSelection))
@if($market)
    @if($tripSelection)
        @include('jordan.live.banner', ['heading' => $tripSelection['replacement'] ? 'Choose a replacement' : 'Choose a service', 'eyebrow' => $tripSelection['stop']->title.' · Day '.$tripSelection['stop']->day_number, 'scene' => 'services'])
        <p class="trip-catalog-back"><a class="text-link" href="{{ route('planner', $tripSelection['trip']) }}#trip-day-{{ $tripSelection['stop']->day_number }}">← Back to itinerary</a></p>
    @else
        @include('jordan.live.banner', ['heading' => 'Experiences in Jordan', 'eyebrow' => 'Discover Jordan', 'scene' => 'services'])
    @endif
@else
    <header class="destinations-banner">
        <div class="destinations-banner__content">
            <p class="kicker">Discover Jordan</p>
            <h1>Destinations</h1>
            <p class="destinations-banner__intro">From Petra’s rose-red sandstone to the shores of the Red Sea, explore Jordan’s most remarkable places.</p>
            <a class="destinations-banner__action" href="{{ route('planner') }}">Plan Your Trip <span aria-hidden="true">→</span></a>
        </div>
        <p class="destinations-banner__caption">Petra, Ma’an</p>
    </header>
@endif
<form class="panel filter-panel filters-row{{ $market ? ' service-filters' : '' }}" method="GET" action="{{ isset($tripSelection) ? request()->url() : route($mode) }}" @unless($market) id="destination-filters" @endunless @if($servicesListing) id="service-filters" aria-label="Filter services" @endif>
    @if($market && request()->filled('provider'))<input type="hidden" name="provider" value="{{ request('provider') }}">@endif
    <label>Search<input type="search" name="q" value="{{ request('q') }}" maxlength="100" @if($servicesListing) placeholder="Search services…" @elseif(!$market) placeholder="Search destinations…" @endif></label>
    <label>Category<select name="{{ $market ? 'type' : 'category' }}"><option value="">All categories</option>
        @foreach($options as $option)@php($value = $market ? $option->name : $option->id)
            <option value="{{ $value }}" @selected((string) request($market ? 'type' : 'category') === (string) $value)>{{ $option->name }}</option>
        @endforeach
    </select></label>
    @unless(isset($tripSelection))
    <label>{{ $market ? 'Destination' : 'Governorate' }}<select name="{{ $market ? 'location' : 'region' }}"><option value="">Anywhere in Jordan</option>
        @foreach($regions as $region)<option value="{{ $region }}" @selected(request($market ? 'location' : 'region') === $region)>{{ $region }}</option>@endforeach
    </select></label>
    @endunless
    @if($market)
        <label>Maximum price (JOD)<input name="price" type="number" min="0" step=".001" value="{{ request('price') }}"></label>
        <label>Travelers<input name="people" type="number" min="1" max="100" value="{{ request('people') }}"></label>
        <label>Guide language<input name="language" value="{{ request('language') }}"></label>
        <label>Guide vehicle<select name="vehicle"><option value="">Any option</option><option value="yes" @selected(request('vehicle')==='yes')>Vehicle included as an option</option><option value="no" @selected(request('vehicle')==='no')>No vehicle</option></select></label>
        <label>Minimum rating<input name="rating" type="number" min="1" max="5" step=".1" value="{{ request('rating') }}"></label>
        <label>From<input name="date" type="date" value="{{ request('date') }}"></label>
        <label>To<input name="end" type="date" value="{{ request('end') }}"></label>
    @endif
    @unless($market)
        <input type="hidden" name="view" value="{{ $view }}">
    @endunless
    <button class="btn">Apply filters</button>
</form>
@if($market)
    @if($servicesListing)
        <section aria-labelledby="service-results-heading">
            <h2 class="service-results-heading" id="service-results-heading">{{ $records->total() }} {{ Str::plural('service', $records->total()) }}</h2>
            @if($records->isEmpty())
                <p class="empty service-results-empty">{{ request()->except('page') ? 'No services match your filters. Try a different search or date range.' : 'There are no services to display.' }}</p>
            @else
                <div class="grid service-results">
                    @foreach($records as $service)
                        @include('jordan.live.service-listing-card', ['eagerImage' => $loop->first])
                    @endforeach
                </div>
            @endif
        </section>
    @else
        <p class="muted">{{ $records->total() }} results</p>
        <div class="grid">@forelse($records as $record) @include('jordan.live.card') @empty <p class="empty">No results match your filters.</p> @endforelse</div>
    @endif
@else
    <div class="destination-toolbar">
        <h2>{{ $records->total() }} {{ Str::plural('Destination', $records->total()) }}</h2>
        <div class="destination-toolbar__controls">
            <label for="destination-sort">Sort by</label>
            <select id="destination-sort" form="destination-filters" name="sort">
                <option value="popular" @selected($sort === 'popular')>Most Popular</option>
                <option value="name" @selected($sort === 'name')>Name A–Z</option>
            </select>
            <div class="destination-view" aria-label="View options">
                @foreach(['grid' => '▦', 'list' => '☷'] as $layout => $icon)
                    <a href="{{ request()->fullUrlWithQuery(['view' => $layout]) }}" aria-label="{{ ucfirst($layout) }} view" @if($view === $layout) aria-current="true" @endif><span aria-hidden="true">{{ $icon }}</span></a>
                @endforeach
            </div>
        </div>
    </div>
    <div class="grid destination-results{{ $view === 'list' ? ' destination-results--list' : '' }}">
        @forelse($records as $record)
            @include('jordan.live.destination-card', ['rating' => $ratings->get($record->id)])
        @empty
            <p class="empty">No results match your filters.</p>
        @endforelse
    </div>
@endif
@include('jordan.live.pager')
@endsection
