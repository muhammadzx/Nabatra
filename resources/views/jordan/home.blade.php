@extends('jordan.layout')
@section('body', 'landing')
@section('content')
<main id="main">
<section class="hero" id="home">
    <div class="hero-image" aria-hidden="true">
        <img class="hero-slide is-active" src="{{ asset('jordan/assets/hero.webp') }}" alt="" data-location="30° 19′ N · 35° 26′ E / PETRA" fetchpriority="high">
        <img class="hero-slide" src="{{ asset('jordan/assets/rum.webp') }}" alt="" data-location="WADI RUM" fetchpriority="low">
        <img class="hero-slide" src="{{ asset('jordan/assets/sea.webp') }}" alt="" data-location="DEAD SEA" fetchpriority="low">
    </div><div class="hero-shade"></div>
    <div class="hero-content"><p class="eyebrow">Discover the Kingdom</p><h1>JORDAN<span>.</span></h1>
        <h2>An extraordinary journey through time</h2>
        <p class="intro">Ancient wonders, untamed landscapes and authentic experiences. Create a journey that belongs to you.</p>
        <a class="cta" href="{{ route('planner') }}">Plan Your Journey</a><a class="story-link" href="#journey">Explore Jordan</a>
    </div>
    <aside class="hero-index" aria-label="Featured destinations">
        @foreach($places->take(3) as $place)<a href="{{ route('destinations',$place->id) }}">{{ $place->name }}</a>@endforeach
    </aside>
    <div class="hero-slider-controls" role="group" aria-label="Hero slideshow" hidden>
        <button type="button" data-hero-previous aria-label="Previous image">←</button>
        <button type="button" data-hero-pause aria-label="Pause slides">Ⅱ</button>
        <button type="button" data-hero-next aria-label="Next image">→</button>
    </div>
    <div class="hero-bottom"><a href="#journey">↓ &nbsp; SCROLL TO EXPLORE</a><span data-hero-location>30° 19′ N &nbsp; 35° 26′ E &nbsp; / &nbsp; PETRA</span></div>
</section>
<section class="section landing-search" aria-label="Find an experience">
    <form class="fields" action="{{ route('marketplace') }}" data-scroll-parallax>
        <label>Destination<select name="location"><option value="">Anywhere in Jordan</option>@foreach($places as $place)<option>{{ $place->name }}</option>@endforeach</select></label>
        <label>From<input name="date" type="date"></label><label>To<input name="end" type="date"></label>
        <label>Travelers<input name="people" type="number" min="1" max="20" value="2"></label>
        <label>Category<select name="type"><option value="">All experiences</option><option>Accommodation</option><option>Restaurant</option><option>Guide</option><option>Activity</option></select></label>
        <button class="cta">Search</button>
    </form>
</section>
<section id="journey" class="journey section">
    <div class="section-head"><div><p class="eyebrow">The Journey</p><h2>A land of iconic <em>wonders.</em></h2></div><p>Trace a route from the Roman streets of Jerash to the waters of Aqaba.</p></div>
    <figure class="treasure-map" data-scroll-parallax>
        <div class="terrain" id="terrain">
            <img class="terrain-image" src="{{ asset('jordan/assets/terrain.webp') }}" alt="" loading="lazy">
            <div class="map-overlay" id="home-map">
                @foreach($places->values() as $index=>$place)
                    @php([$left,$top] = [[28,54],[68,24],[70,72],[82,23],[53,38],[52,83]][$index])
                    <a class="pin" style="left:{{ $left }}%;top:{{ $top }}%" href="{{ route('destinations',$place->id) }}">• {{ $place->name }}</a>
                @endforeach
            </div>
            <div class="treasure-map__compass" aria-hidden="true"><span>N</span></div>
        </div>
        <figcaption class="treasure-map__caption">Illustrative terrain · Select a destination</figcaption>
    </figure>
</section>
<section class="section editorial" id="destinations">
    <div class="section-head"><div><p class="eyebrow">Destinations</p><h2>Places that <em>stay with you.</em></h2></div><p>Explore sandstone cities, highland trails and the Red Sea coast.</p></div>
    <div class="cards home-cards" id="featured" data-scroll-parallax>
        @forelse($places as $place)
            <a class="destination" href="{{ route('destinations',$place->id) }}">
                <img src="{{ asset($place->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                <div><h3>{{ $place->name }}</h3><p>{{ $place->governorate }}</p></div>
            </a>
        @empty<p>No destinations are published yet.</p>@endforelse
    </div>
    <p><a class="outline" href="{{ route('destinations') }}">All destinations</a></p>
</section>
<section class="section experiences">
    <div class="section-head"><div><p class="eyebrow">Experiences</p><h2>Make it <em>your own.</em></h2></div></div><div class="home-services" data-scroll-parallax>
        @foreach([['Accommodation','Stay somewhere extraordinary','camp.webp'],['Restaurant','Taste local traditions','food.webp'],['Guide','Explore with a local guide','siq.webp'],['Activity','Find your next adventure','aqaba.webp']] as [$type,$label,$image])
            <a class="home-service" href="{{ route('marketplace',['type'=>$type]) }}"><img src="{{ asset('jordan/assets/'.$image) }}" alt="" loading="lazy"><p class="eyebrow">{{ $type }}</p><h3>{{ $label }}</h3></a>
        @endforeach
    </div>
</section>
<section class="section planner">
    <div><p class="eyebrow">Your Journey</p><h2>Every journey<br>starts <em>somewhere.</em></h2><p>Set your dates and interests. Customize the suggested itinerary and choose experiences to book.</p><a class="cta" href="{{ route('planner') }}">Start planning</a></div>
    <div class="compass" aria-hidden="true" data-scroll-parallax><span>N</span><i></i><span>S</span></div>
</section>
<section class="section community">
    <p class="eyebrow">Community</p><h2>Travel is better <em>together.</em></h2><p>Ask about a route, find a local recommendation or share your own experience.</p><div class="home-services" data-scroll-parallax>
        @foreach($posts as $post)<a class="home-service" href="{{ route('community',$post) }}"><p class="eyebrow">{{ str($post->post_type)->headline() }}</p><h3>{{ $post->user->first_name }}</h3><p>{{ \Illuminate\Support\Str::limit($post->content,160) }}</p></a>@endforeach
    </div><a class="outline" href="{{ route('community') }}">Explore the community</a>
</section>
<section class="section provider-callout"><div data-scroll-parallax><p class="eyebrow">For local businesses and guides</p><h2>Let travelers <em>find you.</em></h2><p>Apply to list your establishment or independent guiding service.</p></div><a class="cta" href="{{ route('provider', 'apply') }}">Become a provider</a></section>
</main>
@endsection
