@php
    $tabs = [
    'overview'=>'Overview','users'=>'Tourists','applications'=>'Provider applications','providers'=>'Providers','categories'=>'Categories and commission',
    'destinations'=>'Destinations','services'=>'Services','orders'=>'Booking orders','bookings'=>'Bookings','payments'=>'Financials','invoices'=>'Invoices',
    'refunds'=>'Refunds & disputes','compensation'=>'Compensation','earnings'=>'Provider earnings','settlements'=>'Settlements','penalties'=>'Penalties',
    'objections'=>'Refunds & disputes','posts'=>'Community management','comments'=>'Comment moderation','reviews'=>'Reviews','notifications'=>'Notifications','contact'=>'Contact messages',
];
@endphp
@extends('jordan.live.workspace', ['heading'=>'Admin workspace','workspace'=>'admin','tabs'=>$tabs])
@push('head')
    <link rel="stylesheet" href="{{ asset('jordan/admin-sidebar.css') }}?v={{ filemtime(public_path('jordan/admin-sidebar.css')) }}">
@endpush
@if(in_array($tab,['refunds','objections'],true))
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-community.css') }}?v={{ filemtime(public_path('jordan/admin-community.css')) }}">
    @endpush
    @push('scripts')
        <script type="module" src="{{ asset('jordan/admin-disputes.js') }}?v={{ filemtime(public_path('jordan/admin-disputes.js')) }}"></script>
    @endpush
@elseif($tab==='payments')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-community.css') }}?v={{ filemtime(public_path('jordan/admin-community.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('jordan/vendor/chart.umd.js') }}"></script>
        <script type="module" src="{{ asset('jordan/admin-financials.js') }}?v={{ filemtime(public_path('jordan/admin-financials.js')) }}"></script>
    @endpush
@elseif(in_array($tab,['posts','services','bookings','reviews','notifications','contact'],true))
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-community.css') }}?v={{ filemtime(public_path('jordan/admin-community.css')) }}">
    @endpush
@elseif($tab==='destinations')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-destinations.css') }}?v={{ filemtime(public_path('jordan/admin-destinations.css')) }}">
    @endpush
    @push('scripts')
        <script type="module" src="{{ asset('jordan/admin-destinations.js') }}?v={{ filemtime(public_path('jordan/admin-destinations.js')) }}"></script>
    @endpush
@elseif(in_array($tab,['providers','applications'],true))
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-providers.css') }}?v={{ filemtime(public_path('jordan/admin-providers.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('jordan/admin-providers.js') }}?v={{ filemtime(public_path('jordan/admin-providers.js')) }}"></script>
    @endpush
@elseif($tab==='users')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-tourists.css') }}?v={{ filemtime(public_path('jordan/admin-tourists.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('jordan/vendor/chart.umd.js') }}"></script>
        <script type="module" src="{{ asset('jordan/admin-tourists.js') }}?v={{ filemtime(public_path('jordan/admin-tourists.js')) }}"></script>
    @endpush
@elseif($tab==='overview')
    @push('head')
        <link rel="stylesheet" href="{{ asset('jordan/admin-overview.css') }}?v={{ filemtime(public_path('jordan/admin-overview.css')) }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('jordan/vendor/chart.umd.js') }}"></script>
        <script type="module" src="{{ asset('jordan/admin-overview.js') }}?v={{ filemtime(public_path('jordan/admin-overview.js')) }}"></script>
    @endpush
@endif
@push('scripts')
    <script type="module" src="{{ asset('jordan/admin-api.js') }}?v={{ filemtime(public_path('jordan/admin-api.js')) }}"></script>
@endpush
@section('workspace')
@php
    $otherFilters = request()->only('q','status','sort','list','type','destination','group','section','provider','rating','listing','unread');
@endphp
<div class="admin-title-row" dir="ltr">
    <h1>{{ $tabs[$tab] }}</h1>
    @if($tab==='contact')
        <span class="admin-export">{{ $unread }} unread</span>
        @push('scripts')
            <script type="module" src="{{ asset('jordan/admin-contact.js') }}?v={{ filemtime(public_path('jordan/admin-contact.js')) }}"></script>
        @endpush
    @elseif($tab==='notifications')
        <form class="an-read-all" method="post" action="{{ route('account.read') }}">
            @csrf
            <button type="submit">Mark all as read</button>
        </form>
    @elseif($tab==='users')
        <a class="admin-export" href="{{ route('admin', ['tab'=>'users','export'=>'csv'] + $filters + request()->only('from','to')) }}" download>↓ Export data</a>
    @endif
    <form class="admin-period" method="get" action="{{ url()->current() }}" dir="ltr">
    @foreach($otherFilters as $field=>$value)
        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
    @endforeach
    <label>From<input type="datetime-local" required name="from" value="{{ request('from') }}"></label>
    <label>To<input type="datetime-local" required name="to" value="{{ request('to') }}"></label>
    <button class="btn" type="submit">Apply</button>
    <a href="{{ route('admin',['tab'=>$tab,'reset_period'=>1] + $otherFilters) }}">Reset</a>
    </form>
</div>
@if($tab==='contact')
    @include('jordan.live.admin-contact')
@elseif($tab==='notifications')
    @include('jordan.live.admin-notifications')
@elseif(in_array($tab,['refunds','objections'],true))
    @include('jordan.live.admin-disputes')
@elseif($tab==='payments')
    @include('jordan.live.admin-financials')
@elseif(in_array($tab,['providers','applications'],true))
    @include('jordan.live.admin-providers')
@elseif($tab==='users')
    @include('jordan.live.admin-tourists')
@else
<div data-admin-api data-tab="{{ $tab }}" data-endpoint="{{ route('api.admin.overview') }}" data-csrf="{{ csrf_token() }}" class="stack">
    <div data-admin-content class="stack">@include('jordan.live.admin-content')</div>
</div>
@endif
@endsection
