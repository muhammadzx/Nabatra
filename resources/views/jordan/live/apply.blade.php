@extends('jordan.live.page', ['title' => 'Become a provider'])
@section('platform')
@include('jordan.live.banner', ['heading' => 'Become a provider', 'eyebrow' => 'Join the marketplace', 'scene' => 'services'])
@if($profile?->verification_status === 'pending')
    <section class="panel"><h2>Application pending</h2><p>Your license and application are awaiting review.</p></section>
@elseif($profile?->verification_status === 'approved')
    <section class="panel"><h2>Application approved</h2><a class="btn" href="{{ route('provider') }}">Open provider workspace</a></section>
@else
    @if($profile?->verification_status === 'rejected')<p class="error-msg">Application rejected · {{ $profile->rejection_reason }}</p>@endif
    <div class="tabs"><a class="btn secondary" href="{{ route('provider.apply','business') }}">Tourism business</a>
        <a class="btn secondary" href="{{ route('provider.apply','guide') }}">Independent guide</a></div>
    @guest<a class="btn" href="{{ route('login') }}">Sign in to apply</a>
    @else
        @if(in_array($type,['business','guide'],true) && auth()->user()->role==='tourist')
        <form class="panel sheet stack" method="POST" action="{{ route('provider.submit') }}" enctype="multipart/form-data">@csrf
            <input type="hidden" name="provider_type" value="{{ $type }}">
            <label>{{ $type==='guide'?'Professional name':'Business name' }}<input name="business_name" required maxlength="100" value="{{ old('business_name',$profile?->business_name) }}"></label>
            @if($type==='guide')<label>Years of experience<input type="number" name="experience_years" min="0" max="80" value="{{ old('experience_years',$profile?->experience_years) }}"></label>@endif
            <label>Category<select name="category_id"><option value="">Select if applicable</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)old('category_id',$profile?->category_id)===(string)$category->id)>{{ $category->name }}</option>@endforeach</select></label>
            <label>Governorate<input name="governorate" required maxlength="100" value="{{ old('governorate',$profile?->governorate) }}"></label>
            <label>Description<textarea name="description" required maxlength="1500">{{ old('description',$profile?->description) }}</textarea></label>
            <label>License number<input name="license_number" maxlength="100" required value="{{ old('license_number',$profile?->license_number) }}"></label>
            <label>Expiration date<input type="date" name="license_expiry_date" required value="{{ old('license_expiry_date',$profile?->license_expiry_date?->toDateString()) }}"></label>
            <label>License document<input type="file" name="license" required accept=".pdf,.jpg,.jpeg,.png"></label>
            <div><button class="btn">Submit application</button></div>
        </form>
        @endif
    @endauth
@endif
@endsection
