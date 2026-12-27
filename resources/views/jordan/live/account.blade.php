@extends('jordan.live.workspace', ['heading' => 'Traveler account', 'workspace' => 'account', 'tabs' => [
    'overview'=>'Overview','trips'=>'Saved trips','bookings'=>'Bookings','favorites'=>'Favorites','transactions'=>'Transactions',
    'objections'=>'Financial objections','notifications'=>'Notifications','settings'=>'Settings',
]])
@section('workspace')
@if($tab === 'overview')
    <header class="tourism-banner tourism-banner--workspace account-overview__header">
        <div>
            <p class="kicker">Overview</p>
            <h1>Welcome back, {{ $user->first_name }}.</h1>
        </div>
        <a class="btn" href="{{ route('planner') }}">+ Plan a trip</a>
    </header>
    <dl class="account-overview__stats">
        @foreach($counts as $label => $count)
            <div class="panel"><dt>{{ $label }}</dt><dd>{{ $count }}</dd></div>
        @endforeach
    </dl>
    <div class="account-overview__sections">
        <section>
            <h2>Upcoming trip</h2>
            @if($upcomingTrip)
                <article class="panel account-overview__trip">
                    <img src="{{ asset($tripCover ?? 'jordan/assets/terrain.webp') }}" alt="">
                    <div>
                        <h3>{{ $upcomingTrip->title }}</h3>
                        <p>{{ $upcomingTrip->start_date->format('d M') }} – {{ $upcomingTrip->end_date->format('d M') }} · {{ $upcomingTrip->travelers_count }} {{ Str::plural('traveler', $upcomingTrip->travelers_count) }}</p>
                        <a class="btn" href="{{ route('planner', $upcomingTrip) }}">View itinerary</a>
                    </div>
                </article>
            @else
                <p class="panel">You have no upcoming trips.</p>
            @endif
        </section>
        <section>
            <h2>Upcoming bookings</h2>
            <div class="panel account-overview__list">
                @forelse($records as $row)
                    <a class="account-overview__booking-entry" href="{{ route('checkout', $row) }}">
                        <img src="{{ asset($row->service?->destination?->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                        <span><strong>{{ $row->service_name ?? $row->booking_number }}</strong><small>{{ $row->start_at?->format('d M Y, H:i') }}</small></span>
                        <span class="account-overview__booking-arrow" aria-hidden="true">→</span>
                    </a>
                @empty
                    <p>You have no upcoming bookings.</p>
                @endforelse
            </div>
        </section>
        <section>
            <h2>Saved destinations</h2>
            <div class="account-overview__destinations">
                @forelse($savedDestinations as $favorite)
                    <a class="panel" href="{{ route('destinations', $favorite->destination) }}">
                        <img src="{{ asset($favorite->destination->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                        <strong>{{ $favorite->destination->name }}</strong>
                    </a>
                @empty
                    <p class="panel">You have no saved destinations.</p>
                @endforelse
            </div>
        </section>
        <section>
            <h2>Recent activity</h2>
            <ul class="panel account-overview__activity">
                @forelse($recentActivity as $notification)
                        <li>
                            <strong>{{ $notification->title }}</strong>
                            @if($notification->created_at)
                                <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->format('d M Y, H:i') }}</time>
                            @endif
                        </li>
                @empty
                    <li>No recent activity.</li>
                @endforelse
            </ul>
        </section>
    </div>

@else
@if($tab === 'bookings')
<div class="tabs">@foreach([''=>'All','upcoming'=>'Upcoming','previous'=>'Previous','cancelled'=>'Cancelled'] as $key=>$label)
    <a class="tab" href="{{ route('account',['tab'=>'bookings','state'=>$key]) }}" @if(request('state','')===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</div>
@endif
@if($tab === 'settings')
    @include('jordan.live.settings')
@elseif($tab === 'notifications')
    @include('jordan.live.account-notifications')
@elseif(in_array($tab, ['transactions', 'objections'], true))
    @include('jordan.live.account-transactions')
@else
    <div class="account-record-grid account-record-grid--{{ $tab }}">
    @forelse($records as $row)
        @php
            $service = match ($tab) {
                'bookings', 'favorites' => $row->service,
                default => null,
            };
            $destination = match ($tab) {
                'trips' => $row->items->first()?->destination,
                'favorites' => $row->destination ?? $service?->destination,
                default => $service?->destination,
            };
            $provider = $tab === 'favorites' ? $row->provider : null;
            $cover = $service?->media->first()?->image_path ?? $destination?->media->first()?->image_path
                ?? $provider?->media->first()?->image_path;
        @endphp
        <article class="panel">
            <img class="account-record-grid__cover" src="{{ asset($cover ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
            @switch($tab)
                @case('bookings')
                    @php($bookingStatus = $row->status === 'confirmed' && $row->end_at?->isPast() ? 'completed' : $row->status)
                    @include('jordan.live.record-summary', [
                        'title' => $row->service_name ?? $row->booking_number,
                        'status' => str($bookingStatus)->headline(),
                        'statusClass' => 'booking-status--'.$bookingStatus,
                        'headingPrice' => 'JOD '.number_format((float) $row->total_price, 3),
                        'facts' => ['Reference' => $row->booking_number, 'Scheduled' => $row->start_at?->format('d M Y, H:i')],
                        'upcomingDate' => in_array($bookingStatus, ['pending', 'paid', 'confirmed'], true)
                            && $row->start_at?->greaterThanOrEqualTo(now($row->start_at->getTimezone())->startOfDay())
                            ? $row->start_at
                            : null,
                        'url' => route('checkout', $row),
                        'action' => 'View booking',
                    ])
                    @break
                @case('trips')
                    @include('jordan.live.record-summary', ['title' => $row->title, 'status' => str($row->status)->headline(), 'facts' => ['Start date' => $row->start_date->format('d M Y')], 'url' => route('planner', $row), 'action' => 'View trip']) @break
                @case('favorites')
                    @if($row->destination)
                        @include('jordan.live.record-summary', ['title' => $row->destination->name, 'url' => route('destinations', $row->destination_id), 'action' => 'View destination'])
                    @elseif($row->service)
                        @include('jordan.live.record-summary', ['title' => $row->service->name, 'url' => route('marketplace', $row->service_id), 'action' => 'View service'])
                    @elseif($provider)
                        @include('jordan.live.record-summary', ['title' => $provider->business_name, 'url' => route('marketplace', ['provider' => $provider->id]), 'action' => 'View services'])
                    @else
                        @include('jordan.live.record-summary', ['title' => 'Unavailable favorite'])
                    @endif
                    @break
            @endswitch
        </article>
    @empty <p class="empty">There are no records to show.</p> @endforelse
    </div>
    @include('jordan.live.pager')
@endif
@endif
@endsection
