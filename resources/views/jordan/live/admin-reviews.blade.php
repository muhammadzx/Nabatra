<section class="ac-manage ar-page" aria-label="Manage reviews">
    <section class="ac-post ar-summary" aria-label="Published ratings summary">
        <div class="ar-average">
            <strong>{{ $stats['total'] ? number_format($stats['average'],1).' / 5' : '—' }}</strong>
            <span class="ar-stars" aria-hidden="true" style="--fill:{{ $stats['average']*20 }}%">★★★★★</span>
            <small>{{ number_format($stats['total']) }} {{ Str::plural('review',$stats['total']) }}</small>
        </div>
        <div class="af-distribution">
            @foreach(range(5,1) as $rating)
                @php($count = $stats['stars']->get($rating,0))
                <div class="ar-band">
                    <span>{{ $rating }} ★</span>
                    <div class="af-track" aria-hidden="true"><i style="width:{{ 100*$count/max(1,$stats['total']) }}%"></i></div>
                    <span title="{{ number_format($count) }} reviews">{{ number_format(100*$count/max(1,$stats['total']),1) }}%</span>
                </div>
            @endforeach
        </div>
    </section>
    <form class="as-filters ab-filters" method="get" action="{{ route('admin','reviews') }}">
        @foreach(request()->only('from','to') as $key=>$value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <input name="q" type="search" aria-label="Search reviews" placeholder="Search reviews…" maxlength="100" value="{{ request('q') }}">
        <select name="provider" aria-label="Provider">
            <option value="">All providers</option>
            @foreach($reviewProviders as $provider)
                <option value="{{ $provider->id }}" @selected(request('provider')==$provider->id)>{{ $provider->business_name }}</option>
            @endforeach
        </select>
        <select name="rating" aria-label="Rating">
            <option value="">All ratings</option>
            @foreach(range(5,1) as $rating)
                <option value="{{ $rating }}" @selected(request('rating')==$rating)>{{ $rating }} {{ Str::plural('star',$rating) }}</option>
            @endforeach
        </select>
        <button class="btn secondary">Search</button>
    </form>
    @forelse($records as $row)
        @php($booking = $row->booking)
        @php($user = $booking?->user)
        @php($author = trim($user?->first_name.' '.$user?->last_name) ?: 'Guest')
        <article class="ac-post ar-card">
            <div class="ac-author">
                <span class="ac-avatar" aria-hidden="true">
                    @if($user?->profile_image)<img src="{{ asset($user->profile_image) }}" alt="">
                    @else{{ Str::upper(Str::substr($user?->first_name ?? '?',0,1).Str::substr($user?->last_name ?? '',0,1)) }}@endif
                </span>
                <div><h2>{{ $author }}</h2><small>{{ $row->created_at?->format('M j, Y') }}</small></div>
                <span class="ar-stars ar-card-stars" role="img" aria-label="{{ $row->rating }} out of 5 stars" style="--fill:{{ $row->rating*20 }}%">★★★★★</span>
                <form class="ar-visibility" method="post" action="{{ route('admin.save',['reviews',$row->id]) }}" @if($row->status==='published') data-moderation-confirm="review" @endif>
                    @csrf
                    <input type="hidden" name="status" value="{{ $row->status==='published' ? 'hidden' : 'published' }}">
                    @php($action = match($row->status) {'published'=>'Hide review','hidden'=>'Restore review',default=>'Publish review'})
                    <button type="submit" aria-label="{{ $action }}" title="{{ $action }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/>@if($row->status==='published')<path d="M3 3l18 18"/>@endif</svg>
                    </button>
                </form>
            </div>
            <div class="ar-provider">{{ $booking?->service?->provider?->business_name ?? $booking?->service_name }}</div>
            <p>{{ $row->comment }}</p>
            <div class="ac-actions">
                @if($booking)
                    <a href="{{ route('checkout',$booking) }}">View booking ›</a>
                    @if($booking->status==='completed')<span class="as-active">✓ Verified booking</span>@endif
                @endif
                @if($row->status!=='published')<span class="ac-state">{{ Str::headline($row->status) }}</span>@endif
            </div>
        </article>
    @empty
        <p class="empty">No reviews match these filters.</p>
    @endforelse
    @include('jordan.live.pager')
</section>
