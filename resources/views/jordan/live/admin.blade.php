@extends('jordan.live.workspace', ['heading'=>'Admin workspace','workspace'=>'admin','tabs'=>[
    'overview'=>'Overview','users'=>'Users','applications'=>'Provider applications','providers'=>'Providers','categories'=>'Categories and commission',
    'destinations'=>'Destinations','services'=>'Services','orders'=>'Booking orders','bookings'=>'Bookings','payments'=>'Payments','invoices'=>'Invoices',
    'refunds'=>'Refunds','compensation'=>'Compensation','earnings'=>'Provider earnings','settlements'=>'Settlements','penalties'=>'Penalties',
    'objections'=>'Financial objections','posts'=>'Post moderation','comments'=>'Comment moderation','reviews'=>'Review moderation','notifications'=>'Notifications',
]])
@if($tab==='overview')
    @push('scripts')
        <script defer src="{{ asset('jordan/vendor/chart.umd.js') }}"></script>
    @endpush
@endif
@push('scripts')
    <script type="module" src="{{ asset('jordan/admin-api.js') }}"></script>
@endpush
@section('workspace')
<div data-admin-api data-tab="{{ $tab }}" data-endpoint="{{ route('api.admin.overview') }}" data-csrf="{{ csrf_token() }}" class="stack">
    <p data-admin-feedback role="status" hidden></p>
    <div data-admin-content class="stack">@include('jordan.live.admin-content')</div>
</div>
@endsection
