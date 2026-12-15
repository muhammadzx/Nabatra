@extends('jordan.live.workspace', ['heading' => 'Provider workspace', 'workspace' => 'provider', 'tabs' => [
    'overview'=>'Overview','profile'=>'Profile and license','services'=>'Services','resources'=>'Resources','availability'=>'Availability',
    ...($profile->provider_type==='guide'?['coverage'=>'Guide coverage']:[]),'calendar'=>'Booking calendar','bookings'=>'Bookings',
    'reviews'=>'Reviews','wallet'=>'Wallet and settlements','notifications'=>'Notifications',
]])
@section('workspace')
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
@endsection
