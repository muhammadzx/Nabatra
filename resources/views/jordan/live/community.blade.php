@extends('jordan.live.page', ['title' => 'Community'])
@section('platform')
@include('jordan.live.banner', ['heading' => 'Good advice travels', 'eyebrow' => 'Travel community', 'scene' => 'community', 'summary' => 'Share a travel tip, ask a question or find a recommendation.'])
<div class="split"><div class="stack">
    @auth
        <section class="panel"><h2>Start a conversation</h2>
        <form class="stack" action="{{ route('community.store') }}" method="POST" enctype="multipart/form-data">@csrf
            <label>Post type<select name="post_type">@foreach(['experience'=>'Experience','question'=>'Question','discussion'=>'Discussion'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                @if(auth()->user()->role === 'provider' && auth()->user()->providerProfile?->verification_status === 'approved')<option value="promotional">Provider promotion</option>@endif
            </select></label>
            <label>Destination<select name="destination_id"><option value="">None</option>@foreach($places as $place)<option value="{{ $place->id }}">{{ $place->name }}</option>@endforeach</select></label>
            <label>What would you like to share?<textarea name="content" maxlength="1500" required>{{ old('content') }}</textarea></label>
            <label>Images (up to four)<input type="file" name="images[]" multiple accept="image/png,image/jpeg,image/webp"></label>
            <div><button class="btn">Publish post</button></div>
        </form></section>
    @else <div><a class="btn" href="{{ route('login') }}">Sign in to join the conversation</a></div>@endauth
    <div class="tabs">@foreach([''=>'All','experience'=>'Experiences','question'=>'Questions','discussion'=>'Discussions','promotional'=>'Promotions'] as $key=>$label)
        <a class="tab" href="{{ route('community',['type'=>$key]) }}">{{ $label }}</a>@endforeach</div>
    @forelse($posts as $post) @include('jordan.live.post',['depth'=>0]) @empty <p class="empty">No conversations to show.</p> @endforelse
    @include('jordan.live.pager',['records'=>$posts])
</div><aside class="panel stack"><h2>Explore by destination</h2>
    @foreach($places->take(8) as $place)<a class="text-link" href="{{ route('destinations',$place->id) }}">{{ $place->name }}</a>@endforeach
</aside></div>
@endsection
