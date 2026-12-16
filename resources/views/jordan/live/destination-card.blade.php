@php($destinationUrl = route('destinations', $record->id))
<article class="listing destination-card">
    <div class="destination-card__photo">
        <a href="{{ $destinationUrl }}" tabindex="-1" aria-hidden="true">
            <img src="{{ asset($record->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy" width="640" height="320">
        </a>
        @auth
            <form method="POST" action="{{ route('account.favorite', ['destination', $record->id]) }}">
                @csrf
                <button class="destination-save" type="submit" aria-label="{{ $record->is_saved ? 'Remove '.$record->name.' from favorites' : 'Save '.$record->name.' to favorites' }}" aria-pressed="{{ $record->is_saved ? 'true' : 'false' }}">
                    <span aria-hidden="true">{{ $record->is_saved ? '♥' : '♡' }}</span>
                </button>
            </form>
        @else
            <a class="destination-save" href="{{ route('login') }}" aria-label="Sign in to save {{ $record->name }}"><span aria-hidden="true">♡</span></a>
        @endauth
    </div>
    <div class="content">
        <p class="destination-card__category">{{ $record->category->name }}</p>
        <h3><a href="{{ $destinationUrl }}">{{ $record->name }}</a></h3>
        <p>{{ Str::limit($record->description ?? '', 165) }}</p>
        <div class="destination-card__meta">
            @if($rating)
                <span aria-label="{{ number_format((float) $rating->average, 1) }} out of 5 from {{ $rating->total }} reviews">
                    <span class="destination-card__star" aria-hidden="true">★</span> {{ number_format((float) $rating->average, 1) }} <span class="muted">({{ $rating->total }})</span>
                </span>
            @endif
            <span><span class="destination-pin" aria-hidden="true"></span>{{ $record->governorate }}</span>
            <a href="{{ $destinationUrl }}" aria-label="Explore {{ $record->name }}">→</a>
        </div>
    </div>
</article>
