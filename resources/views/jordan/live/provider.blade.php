@extends('jordan.live.workspace', ['heading' => 'Provider workspace', 'workspace' => 'provider', 'tabs' => [
    'overview'=>'Overview','profile'=>'Profile and license','services'=>'Services','resources'=>'Resources','availability'=>'Availability',
    ...($profile->provider_type==='guide'?['coverage'=>'Guide coverage']:[]),'calendar'=>'Booking calendar','bookings'=>'Bookings',
    'reviews'=>'Reviews','wallet'=>'Wallet and settlements','notifications'=>'Notifications',
]])
@section('workspace')
@if($tab === 'overview')
    @php
        $providerDisplayType = match($overviewType) {
            'guide' => 'Tour guide',
            'restaurant' => 'Restaurant',
            'hotel', 'camp', 'guesthouse' => 'Accommodation',
            default => 'Tourism business',
        };
        $maxMonthly = max(1, $overviewMonthly->max('amount'));
    @endphp
    <section class="provider-overview" aria-labelledby="provider-overview-title">
        <header class="provider-overview__heading">
            <div><p class="kicker">{{ $providerDisplayType }} · {{ str($profile->verification_status)->headline() }}</p>
                <h1 id="provider-overview-title">Overview</h1>
                <p class="muted">Welcome back, {{ $profile->user->first_name }}. Here’s what needs your attention.</p></div>
            <a class="btn" href="{{ route('provider', 'services') }}">+ Add service</a>
        </header>

        <div class="provider-overview__metrics">
            @foreach($overviewMetrics as $label => $value)
                <article class="provider-overview__metric"><span>{{ $label }}</span><strong>{{ $value }}</strong></article>
            @endforeach
        </div>

        <section class="provider-overview__attention" aria-label="Requires attention">
            <div><strong>Requires attention</strong>
                <p>{{ $overviewAttention['bookings'] }} booking request{{ $overviewAttention['bookings'] === 1 ? '' : 's' }} · {{ $overviewAttention['objections'] }} financial objection{{ $overviewAttention['objections'] === 1 ? '' : 's' }}</p></div>
            @if($overviewAttention['bookings'] || $overviewAttention['objections'])<a href="{{ route('provider', $overviewAttention['bookings'] ? 'bookings' : 'wallet') }}">Review <span aria-hidden="true">›</span></a>
            @else<span class="provider-overview__clear">You’re all caught up</span>@endif
        </section>

        <div class="provider-overview__grid">
            <section class="provider-overview__panel provider-overview__earnings">
                <div class="provider-overview__panel-title"><div><h2>Earnings overview</h2><strong>{{ $overviewMetrics['Total earnings'] }}</strong></div><a href="{{ route('provider', 'wallet') }}">View details</a></div>
                <div class="provider-overview__chart" role="img" aria-label="Recorded earnings for the last six months">
                    @foreach($overviewMonthly as $month)
                        <div class="provider-overview__bar-group"><div class="provider-overview__bar" style="--bar-height: {{ max(4, ($month['amount'] / $maxMonthly) * 100) }}%" title="JOD {{ number_format($month['amount'], 3) }}"></div><span>{{ $month['label'] }}</span></div>
                    @endforeach
                </div>
            </section>

            <section class="provider-overview__panel provider-overview__wallet">
                <h2>Wallet summary</h2>
                <span class="muted">Available balance</span><strong class="provider-overview__balance">{{ $overviewWallet['available'] }}</strong>
                <dl><div><dt>Pending settlement</dt><dd>{{ $overviewWallet['pending'] }}</dd></div>
                    <div><dt>Frozen earnings</dt><dd>{{ $overviewWallet['frozen'] }}</dd></div>
                    <div><dt>Platform commissions</dt><dd>{{ $overviewWallet['commission'] }}</dd></div></dl>
                <p class="provider-overview__settlement">Earnings become available according to the 30-day settlement schedule.</p>
                <a class="btn secondary" href="{{ route('provider', 'wallet') }}">View wallet</a>
            </section>

            <section class="provider-overview__panel provider-overview__bookings">
                <div class="provider-overview__panel-title"><h2>Upcoming {{ strtolower($overviewLabels['booking']) }}</h2><a href="{{ route('provider', 'bookings') }}">All bookings</a></div>
                @forelse($overviewBookings as $booking)
                    <a class="provider-overview__booking" href="{{ route('provider', 'bookings') }}">
                        <span class="provider-overview__booking-date">{{ $booking->start_at?->format('d') ?? '—' }}<small>{{ $booking->start_at?->format('M') ?? 'Date pending' }}</small></span>
                        <span class="provider-overview__booking-info"><strong>{{ $booking->service_name ?? $booking->service?->name ?? 'Service booking' }}</strong><small>{{ $booking->user?->first_name }} {{ $booking->user?->last_name }} · {{ $overviewLabels['date'] }}: {{ $booking->start_at?->format('D, d M · H:i') ?? 'Date to be confirmed' }}@if(in_array($overviewType, ['hotel','camp','guesthouse'], true) && $booking->end_at) · Check-out {{ $booking->end_at->format('D, d M · H:i') }}@endif</small></span>
                        <span class="provider-overview__status provider-overview__status--{{ $booking->status }}">{{ str($booking->status)->headline() }}</span>
                    </a>
                @empty<p class="provider-overview__empty">No upcoming bookings yet.</p>@endforelse
            </section>

            <section class="provider-overview__panel provider-overview__services">
                <div class="provider-overview__panel-title"><h2>{{ $overviewLabels['services'] }}</h2><a href="{{ route('provider', 'services') }}">Manage</a></div>
                @forelse($overviewServices as $service)
                    <div class="provider-overview__service"><span class="provider-overview__service-mark" aria-hidden="true">{{ mb_substr($service->name, 0, 1) }}</span>
                        <span><strong>{{ $service->name }}</strong><small>{{ $service->destination?->name ?? 'Jordan' }} · {{ str($service->status)->headline() }}</small></span>
                        <span class="provider-overview__price">JOD {{ number_format((float) $service->price, 3) }}<small>/ {{ $service->pricing_type === 'booking' ? 'reservation' : $service->pricing_type }}</small></span>
                    </div>
                @empty<p class="provider-overview__empty">Add your first service to start receiving bookings.</p>@endforelse
            </section>
        </div>
    </section>
@else
<p class="lead">{{ $profile->business_name }} · {{ str($profile->provider_type)->headline() }}</p>
@if($tab==='notifications')
    @include('jordan.live.notifications')
@elseif($tab==='settings')
    @include('jordan.live.settings')
@elseif($tab==='coverage')
    <form class="panel stack" method="POST" action="{{ route('provider.save','coverage') }}">@csrf
        <label>Languages (comma-separated)<input name="languages" value="{{ implode(', ',$languages) }}" maxlength="250"></label>
        <fieldset><legend>Covered destinations</legend><div class="checks">
            @foreach($places as $place)<label><input type="checkbox" name="places[]" value="{{ $place->id }}" @checked(in_array($place->id,$covered))>{{ $place->name }}</label>@endforeach
        </div></fieldset><div><button class="btn">Save coverage</button></div>
    </form>
@elseif($tab==='profile')
    <section class="panel stack">
        <dl class="record-summary__facts">
            <div><dt>License number</dt><dd>{{ $profile->license_number }}</dd></div>
            <div><dt>Expires</dt><dd>{{ $profile->license_expiry_date->format('d M Y') }}</dd></div>
        </dl>
        <p><a class="btn secondary" href="{{ route('provider.license',$profile) }}">Download submitted license</a></p>
        <form class="stack" method="POST" action="{{ route('provider.save','profile') }}">@csrf
            @include('jordan.live.work-fields',['values'=>$profile->getAttributes(),'fields'=>[
                'business_name'=>['Public name','text',null,true],'description'=>['Description','textarea'],'governorate'=>['Governorate','text',null,true],
                'address'=>['Address','text'],'contact_email'=>['Contact email','email'],'contact_phone'=>['Contact phone','text'],
                'website_url'=>['Website','url'],'menu_url'=>['External menu','url'],'experience_years'=>['Years of experience','number'],
            ]])<div><button class="btn">Save profile</button></div>
        </form>
    </section>
@elseif(in_array($tab,['services','resources','availability'],true))
    @php
        $status = ['active'=>'Active','inactive'=>'Inactive'];
        $yes = [1=>'Yes',0=>'No'];
        $fields = match($tab) {
            'services'=>[
                'name'=>['Name','text',null,true],'description'=>['Description','textarea',null,true],
                'category_id'=>['Category','select',$categories->pluck('name','id')->all(),true],
                'destination_id'=>['Destination','select',$places->pluck('name','id')->all()],
                'service_type'=>['Service type','select',$profile->provider_type==='guide'?['guide'=>'Guide']:['hotel'=>'Hotel','camp'=>'Camp','guesthouse'=>'Guesthouse','restaurant'=>'Restaurant','activity'=>'Activity'],true],
                'price'=>['Price (JOD)','number','.001',true],
                'pricing_type'=>['Unit','select',['person'=>'Person','group'=>'Group','night'=>'Night','day'=>'Day','hour'=>'Hour','booking'=>'Booking'],true],
                'booking_type'=>['Availability model','select',['resource'=>'Resource','appointment'=>'Appointment','capacity'=>'Capacity','full_day'=>'Full day'],true],
                'max_participants'=>['Participants','number',1,true],'duration_minutes'=>['Duration (minutes)','number',1,true],
                'requirements'=>['Requirements','textarea'],'status'=>['Status','select',$status,true],
            ],
            'resources'=>[
                'name'=>['Resource name','text',null,true],'description'=>['Description','textarea'],
                'service_id'=>['Service (leave blank for a vehicle)','select',$services->pluck('name','id')->all()],
                'resource_type'=>['Type','select',$profile->provider_type==='guide'?['vehicle'=>'Vehicle']:['room'=>'Room','table'=>'Table','tent'=>'Tent'],true],
                'resource_number'=>['Resource number','text'],'capacity'=>['Capacity','number',1,true],'price'=>['Price (JOD)','number','.001',true],
                'beds_count'=>['Beds','number'],'vehicle_brand'=>['Vehicle brand','text'],'vehicle_model'=>['Vehicle model','text'],
                'vehicle_year'=>['Vehicle year','number'],'luggage_capacity'=>['Luggage capacity','number'],
                'has_air_conditioning'=>['Air conditioning','select',$yes],'status'=>['Status','select',$status,true],
            ],
            'availability'=>[
                'service_id'=>['Service','select',$services->pluck('name','id')->all(),true],
                'resource_id'=>['Resource','select',$resources->pluck('name','id')->all()],
                'availability_type'=>['Rule type','select',['recurring'=>'Recurring','specific_date'=>'Specific date'],true],
                'day_of_week'=>['Day of week','select',['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday']],
                'available_date'=>['Specific date','date'],'start_time'=>['Start','time',null,true],'end_time'=>['End','time',null,true],
                'capacity'=>['Capacity override','number'],'is_available'=>['Open','select',$yes,true],'is_active'=>['Active','select',$yes,true],
            ],
        };
    @endphp
    <section class="panel"><details><summary>{{ match($tab){'services'=>'Add service','resources'=>'Add resource','availability'=>'Add availability rule'} }}</summary>
        <form class="stack" method="POST" action="{{ route('provider.save',$tab) }}">@csrf
            @include('jordan.live.work-fields',['values'=>array_replace(['status'=>'active','is_available'=>1,'is_active'=>1,'start_time'=>'09:00','end_time'=>'17:00'],old()),'fields'=>$fields])
            <div><button class="btn">Create</button></div>
        </form>
    </details></section>
    @forelse($records as $row)
        <section class="panel"><details>
            <summary class="record-summary__toggle"><span>{{ $row->name ?? $row->service?->name }}</span><span class="record-summary__status">{{ $row->status ? str($row->status)->headline() : ($row->is_available ? 'Open' : 'Blocked') }}</span></summary>
            <form class="stack" method="POST" action="{{ route('provider.save',[$tab,$row->id]) }}">@csrf
                @php($values = $row->getAttributes())
                @if($tab==='availability')@php($values = array_replace($values,['start_time'=>substr($row->start_time,0,5),'end_time'=>substr($row->end_time,0,5)]))@endif
                @include('jordan.live.work-fields',['values'=>$values,'fields'=>$fields])
                <div><button class="btn">Save changes</button></div>
            </form>
        </details></section>
    @empty<p class="empty">There are no records to show.</p>@endforelse
@else
    @if($tab==='calendar')
        <form class="panel filters-row" method="GET" action="{{ route('provider','calendar') }}"><label>Calendar month<input type="month" name="month" value="{{ request('month',now()->format('Y-m')) }}"></label><button class="btn">Show month</button></form>
    @endif
    @if($tab==='wallet')<p class="notice">Informational wallet. Standalone services settle after 30 days, and trips settle 30 days after the end of the trip. Open objections freeze their booking earnings.</p>@endif
    @forelse($records as $row)
        <article class="panel">
            @if($tab==='wallet')
                @include('jordan.live.record-summary', ['title' => str($row->transaction_type)->headline(), 'status' => str($row->status)->headline(), 'facts' => ['Service' => $row->booking->service_name, 'Amount' => $row->amount !== null ? 'JOD '.$row->amount : null], 'url' => route('checkout', $row->booking), 'action' => 'View booking'])
            @elseif($tab==='reviews')
                @include('jordan.live.record-summary', ['title' => $row->booking->service_name, 'facts' => ['Rating' => $row->rating.'/5']])
                <p>{{ $row->comment }}</p>
            @else
                @include('jordan.live.booking-record', ['bookingRecord' => $row])
            @endif
        </article>
    @empty <p class="empty">There are no records to show.</p> @endforelse
    @include('jordan.live.pager')
@endif
@endif
@endsection
