@extends('jordan.live.page', ['title' => 'Community'])
@section('platform')
<div class="community-layout">
    <aside class="community-layout__filters">
        <nav class="panel community-filter" aria-label="Community posts">
            <h2>Community</h2>
            @foreach(['' => 'All posts', 'experience' => 'Experiences', 'discussion' => 'Discussions', 'question' => 'Questions', 'promotional' => 'Promotions'] as $type => $label)
                <a href="{{ route('community', array_merge(Arr::except($filters, ['type', 'mine']), $type ? ['type' => $type] : [])) }}" @if(!request()->boolean('mine') && ($filters['type'] ?? '') === $type) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            @auth
                <a href="{{ route('community', array_merge(Arr::except($filters, ['type', 'mine']), ['mine' => 1])) }}" @if(request()->boolean('mine')) aria-current="page" @endif>My posts</a>
            @endauth
        </nav>
        <section class="panel community-guidelines" aria-labelledby="community-guidelines-title">
            <h2 id="community-guidelines-title">A helpful community</h2>
            <ul>
                <li>Share advice from your own experience.</li>
                <li>Tag the destination to help other travelers.</li>
                <li>Keep questions and replies kind and useful.</li>
            </ul>
        </section>
    </aside>

    <div class="community-layout__feed">
        <div class="community-feed-header">
            <h1>Travel Community</h1>
            @auth
                <button class="btn" type="button" data-open-community-composer>+ Create post</button>
            @else
                <a class="btn" href="{{ route('login') }}">Sign in to post</a>
            @endauth
        </div>
        <form class="community-search" role="search" action="{{ route('community') }}" method="GET">
            @foreach(Arr::except($filters, 'q') as $key => $value)
                @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <input name="q" type="search" aria-label="Search community" placeholder="Search community…" maxlength="150" value="{{ $filters['q'] ?? '' }}">
            <button class="btn secondary" type="submit">Search</button>
        </form>
        <div class="stack" data-community-feed>
            @forelse($posts as $post)
                @include('jordan.live.post')
            @empty
                <p class="empty" data-community-empty>No conversations to show.</p>
            @endforelse
        </div>
        @include('jordan.live.pager', ['records' => $posts])
    </div>

    <aside class="community-layout__aside">
        @if($popularPlaces->isNotEmpty())
            <section class="panel community-popular">
                <h2>Popular destinations</h2>
                @foreach($popularPlaces as $place)
                    <a href="{{ route('community', ['destination' => $place->id]) }}">
                        <img src="{{ asset($place->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy">
                        <span><strong>{{ $place->name }}</strong><small>{{ $place->conversations_count }} {{ Str::plural('post', $place->conversations_count) }}</small></span>
                    </a>
                @endforeach
            </section>
        @endif
        <section class="panel community-planner">
            <h2>Plan your next adventure</h2>
            <a class="btn" href="{{ route('planner', ['mode' => 'ai']) }}">AI Trip Planner</a>
        </section>
    </aside>
</div>
@auth
    @include('jordan.live.community-composer')
@endauth
<dialog class="community-image-viewer" data-community-image-viewer aria-label="Image viewer">
    <div class="community-image-viewer__header">
        <span data-community-image-count aria-live="polite"></span>
        <button type="button" data-close-community-image aria-label="Close image viewer">×</button>
    </div>
    <div class="community-image-viewer__stage" tabindex="0" aria-label="Post images">
        <button class="community-image-viewer__nav community-image-viewer__nav--previous" type="button" data-community-image-previous aria-label="Previous image">‹</button>
        <img data-community-image-main alt="">
        <button class="community-image-viewer__nav community-image-viewer__nav--next" type="button" data-community-image-next aria-label="Next image">›</button>
    </div>
</dialog>
@endsection
@push('scripts')
    <script type="module" src="{{ asset('jordan/community-comments.js') }}?v={{ filemtime(public_path('jordan/community-comments.js')) }}"></script>
    @auth<script type="module" src="{{ asset('jordan/community-composer.js') }}?v={{ filemtime(public_path('jordan/community-composer.js')) }}"></script>@endauth
@endpush
