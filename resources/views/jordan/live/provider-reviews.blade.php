@push('head')
<link rel="stylesheet" href="{{ asset('jordan/provider-reviews.css') }}?v={{ filemtime(public_path('jordan/provider-reviews.css')) }}">
@endpush
<section class="provider-services-page partner-reviews" aria-labelledby="reviews-title">
    <div class="provider-services__heading"><h1 id="reviews-title">Reviews</h1></div>
    <div class="pr-summary">
        <div class="pr-score">
            <strong>{{ $total ? number_format($average, 1) : '—' }}</strong>
            <span class="pr-stars" aria-hidden="true" style="--fill:{{ $average * 20 }}%">★★★★★</span>
            <span>{{ $total }} {{ Str::plural('review', $total) }}</span>
        </div>
        <div class="pr-bars">
            @foreach(range(5,1) as $stars)
                @php
                    $count = $distribution->get($stars, 0);
                @endphp
                <div><span>{{ $stars }} ★</span><span class="pr-track"><i style="width:{{ $total ? $count * 100 / $total : 0 }}%"></i></span><span>{{ $count }}</span></div>
            @endforeach
        </div>
    </div>
    <div class="pr-toolbar">
        <h2>Customer reviews</h2>
        <form method="get" action="{{ route('provider', 'reviews') }}" onchange="this.requestSubmit()">
            <select name="service" aria-label="Filter by service">
                <option value="">All services</option>
                @foreach($services as $id => $label)
                    <option value="{{ $id }}" @selected($service == $id)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="rating" aria-label="Filter by rating">
                <option value="">All ratings</option>
                @foreach(range(5,1) as $stars)
                    <option value="{{ $stars }}" @selected($rating === $stars)>{{ $stars }} {{ Str::plural('star', $stars) }}</option>
                @endforeach
            </select>
            <noscript><button class="btn">Filter</button></noscript>
        </form>
    </div>
    @forelse($records as $review)
        @php
            $customer = $review->booking->user;
            $name = trim($customer?->first_name.' '.$customer?->last_name) ?: 'Traveler';
            $initials = mb_strtoupper(mb_substr($name, 0, 1).mb_substr($customer?->last_name ?? '', 0, 1));
        @endphp
        <article class="pr-review">
            <div class="pr-author">
                <span class="pr-avatar" aria-hidden="true">{{ $initials }}</span>
                <div><strong dir="auto">{{ $name }}</strong><time datetime="{{ $review->created_at?->toDateString() }}">{{ $review->created_at?->format('M j, Y') }}</time></div>
                <span class="pr-stars" role="img" aria-label="{{ $review->rating }} out of 5 stars" style="--fill:{{ $review->rating * 20 }}%">★★★★★</span>
            </div>
            <div class="pr-service" dir="auto">{{ $review->booking->service_name }}</div>
            @if(filled($review->comment))<p dir="auto">{{ $review->comment }}</p>@endif
            <div class="pr-verified">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 3 6v6c0 5 5 9 9 10 4-1 9-5 9-10V6Z"/><path d="m8 12 3 3 5-6"/></svg>
                Verified booking
            </div>
        </article>
    @empty
        <p class="pr-review">{{ $total ? 'No reviews match this rating.' : 'No published reviews yet.' }}</p>
    @endforelse
    @include('jordan.live.pager')
</section>
