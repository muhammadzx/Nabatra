    <div class="post-meta">
        <span class="community-post__avatar" aria-hidden="true">{{ mb_substr($post->provider?->business_name ?? $post->user->first_name, 0, 1) }}</span>
        <div>
            @if($post->user->status === 'active')
                <a class="community-comments__author" href="{{ route('community.profile', $post->user) }}">{{ $authorName }}</a>
            @else
                <strong>{{ $authorName }}</strong>
            @endif
            <div class="community-post__meta">
                <time datetime="{{ $post->created_at->toIso8601String() }}">{{ $post->created_at->diffForHumans() }}</time>
                @if($post->destination)<a class="text-link" href="{{ route('destinations', $post->destination_id) }}">{{ $post->destination->name }}</a>@endif
            </div>
        </div>
        @if($post->provider?->verification_status === 'approved')<span class="badge">Verified provider</span>@endif
        <span class="badge">{{ $post->shared_post_id ? 'Reposted' : str($post->post_type)->headline() }}</span>
    </div>
    @if($post->title)
        <h3 class="community-post__title" dir="auto">{{ $post->title }}</h3>
    @endif
    @if(filled($post->content))
        <p class="post-text" dir="auto">{{ $preview && !$post->shared_post_id ? Str::limit($post->content, 220) : $post->content }}</p>
    @endif
    @if($preview && !$post->shared_post_id && Str::length($post->content) > 220)
        <button class="community-comments__link community-post__more" type="button" popovertarget="comments-{{ $post->id }}">See more</button>
    @endif
    @if($post->shared_post_id)
        @if($original = $post->sharedPost)
            <div class="community-post__shared">
                @include('jordan.live.community-post-content', [
                    'post' => $original,
                    'authorName' => $original->provider?->business_name ?? trim($original->user->first_name.' '.$original->user->last_name),
                    'preview' => false,
                ])
                <a class="community-comments__link" href="{{ route('community', $original) }}">View original post</a>
            </div>
        @else
            <p class="muted">Original post is unavailable.</p>
        @endif
    @endif
    @if($post->media->isNotEmpty())
        <div class="community-post__gallery community-post__gallery--{{ $post->media->count() }}">
            @foreach($post->media as $image)
                <button class="community-post__image-open" type="button" data-view-community-image="{{ asset($image->image_path) }}" data-image-alt="Image from {{ $post->user->first_name }}" aria-label="View image {{ $loop->iteration }} of {{ $post->media->count() }}">
                    <img src="{{ asset($image->image_path) }}" alt="Image from {{ $post->user->first_name }}" loading="lazy">
                </button>
            @endforeach
        </div>
    @endif
