<article class="panel community-post">
    @php
        $authorName = $post->provider?->business_name ?? trim($post->user->first_name.' '.$post->user->last_name);
        $commentCount = $post->replies->count() + $post->replies->sum(fn ($reply) => $reply->replies->count());
    @endphp
    @include('jordan.live.community-post-content', ['preview' => true])
    @include('jordan.live.community-post-actions', ['insideThread' => false])
    <section class="panel booking-detail__popover community-comments" popover id="comments-{{ $post->id }}" aria-labelledby="comments-title-{{ $post->id }}">
        <div class="community-comments__header">
            <h2 id="comments-title-{{ $post->id }}">Post by <bdi>{{ $authorName }}</bdi></h2>
            <button class="btn secondary" type="button" popovertarget="comments-{{ $post->id }}" popovertargetaction="hide" aria-label="Close post">×</button>
        </div>
        <div class="community-comments__scroll">
            <div class="community-comments__original">
                @include('jordan.live.community-post-content', ['preview' => false])
                @include('jordan.live.community-post-actions', ['insideThread' => true])
            </div>
            <div class="community-comments__list" id="replies-{{ $post->id }}" aria-live="polite" tabindex="-1">
                @forelse($post->replies as $reply)
                    @include('jordan.live.community-comment', ['comment' => $reply, 'canReply' => true])
                @empty
                    <p class="muted" data-empty-comments>No comments yet.</p>
                @endforelse
            </div>
        </div>
        <div class="community-comments__footer">
            @auth
                <span class="community-post__avatar" aria-hidden="true">{{ mb_substr(auth()->user()->first_name, 0, 1) }}</span>
                @include('jordan.live.community-comment-form', ['parent' => $post])
            @else
                <a class="btn secondary" href="{{ route('login') }}">Sign in to comment</a>
            @endauth
        </div>
    </section>
</article>
