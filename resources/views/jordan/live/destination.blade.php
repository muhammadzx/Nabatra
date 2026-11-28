@extends('jordan.live.page', ['title' => $place->name])
@section('platform')
<nav class="crumb"><a href="{{ route('destinations') }}">Destinations</a></nav>
@include('jordan.live.banner', ['heading' => $place->name, 'eyebrow' => $place->category->name.' · '.$place->governorate, 'summary' => $place->description, 'scene' => 'heritage'])
<div class="split">
    <div class="stack">
        <img class="detail-image" src="{{ asset($place->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="{{ $place->name }}">
        @if($place->media->count()>1)<div class="gallery">@foreach($place->media->skip(1) as $image)<img src="{{ asset($image->image_path) }}" alt="{{ $place->name }}" loading="lazy">@endforeach</div>@endif
        <section class="panel"><h2>History and highlights</h2><p>{{ $place->history }}</p><p>{{ $place->famous_for }}</p></section>
    </div>
    <aside class="panel stack">
        <h2>Plan your visit</h2>
        <div>Suggested duration · {{ $place->recommended_duration ?? 'Varies' }} @if($place->recommended_duration) minutes @endif</div>
        <div>Entry fee · {{ $place->entry_fee === null ? 'Varies' : 'JOD '.number_format((float) $place->entry_fee,3) }}</div>
        @if($place->official_url)<a class="text-link" href="{{ $place->official_url }}" rel="noopener noreferrer">Official visitor information</a>@endif
        <div class="actions"><a class="btn" href="{{ route('planner', ['destination' => $place->id]) }}">Add to new trip</a>
        @auth<form method="POST" action="{{ route('account.favorite', ['destination', $place->id]) }}">@csrf<button class="btn secondary">Toggle favorite</button></form>@endauth</div>
    </aside>
</div>
<h2>Nearby experiences and guides</h2>
<div class="grid">@forelse($services as $record) @include('jordan.live.card') @empty <p class="empty">There are no current listings for this destination.</p> @endforelse</div>
<section class="panel stack destination-reviews" id="traveler-reviews">
    <h2>Reviews of experiences at this destination</h2>
    @forelse($reviews as $review)
        <div>
            <strong>★ {{ $review->rating }}/5</strong>
            @if($review->booking->service)<a class="text-link" href="{{ route('marketplace', $review->booking->service) }}">{{ $review->booking->service->name }}</a>@endif
            @if($review->comment)<p>{{ $review->comment }}</p>@endif
        </div>
    @empty<p class="empty">There are no published experience reviews for this destination.</p>@endforelse
</section>
@endsection
