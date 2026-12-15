<div class="community-post__actions">
    @auth
        <form method="POST" action="{{ route('community.react', $post) }}" data-community-reaction>
            @csrf
            <button class="community-post__icon-action" type="submit" aria-label="Mark as helpful" title="Helpful">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.7 5.5a5 5 0 0 0-7.1 0L12 7.1l-1.6-1.6a5 5 0 0 0-7.1 7.1L12 21l8.7-8.4a5 5 0 0 0 0-7.1Z"/></svg>
                <span data-post-helpful>{{ $post->helpful }}</span>
            </button>
            <p class="error-msg" role="alert" hidden></p>
        </form>
    @else
        <span class="community-post__icon-action" aria-label="Helpful reactions">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.7 5.5a5 5 0 0 0-7.1 0L12 7.1l-1.6-1.6a5 5 0 0 0-7.1 7.1L12 21l8.7-8.4a5 5 0 0 0 0-7.1Z"/></svg>
            {{ $post->helpful }}
        </span>
    @endauth
    <button class="community-post__icon-action" type="button" aria-label="View comments" title="Comments"
        @if($insideThread) data-jump-comments @else popovertarget="comments-{{ $post->id }}" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.8 8.8 0 0 1-9 8.5 9.8 9.8 0 0 1-3.4-.6L4 21l1.4-4.1A8 8 0 0 1 3 11.5 8.8 8.8 0 0 1 12 3a8.8 8.8 0 0 1 9 8.5Z"/></svg>
        <span data-comment-count>{{ $commentCount }}</span>
    </button>
    @php
        $shareId = 'share-'.$post->id.($insideThread ? '-thread' : '-feed');
        $shareUrl = route('community', $post);
    @endphp
    <button class="community-post__icon-action" type="button" popovertarget="{{ $shareId }}" aria-label="Share post" title="Share">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4l7 7-7 7v-4c-4.7 0-7.7 1.3-11 4.5C4 12 7.5 8 14 8V4Z"/></svg>
    </button>
    <section class="panel booking-detail__popover community-share" id="{{ $shareId }}" popover aria-labelledby="{{ $shareId }}-title">
        <div class="booking-detail__section-head">
            <h2 id="{{ $shareId }}-title">Share</h2>
            <button class="btn secondary" type="button" popovertarget="{{ $shareId }}" popovertargetaction="hide" aria-label="Close sharing options">×</button>
        </div>
        @auth
            <form class="community-share__composer" method="POST" action="{{ route('community.share', $post) }}" data-community-share-form>
                @csrf
                <div class="post-meta">
                    <span class="community-post__avatar" aria-hidden="true">{{ mb_substr(auth()->user()->first_name, 0, 1) }}</span>
                    <div>
                        <strong>{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}</strong>
                        <div class="community-post__meta"><span>Community feed</span><span>Public</span></div>
                    </div>
                </div>
                <textarea name="content" aria-label="Add an optional comment" placeholder="Say something about this…" rows="3" maxlength="1500" dir="auto"></textarea>
                <button class="btn" type="submit">Share now</button>
                <p class="error-msg" role="alert" hidden></p>
            </form>
        @else
            <p><a class="btn secondary" href="{{ route('login') }}">Sign in to share to Community</a></p>
        @endauth
        <div class="community-share__external">
            <h3>Share to</h3>
            <div class="actions">
                <button class="btn secondary" type="button" data-copy-post>Copy link</button>
                <a class="btn secondary" href="https://wa.me/?text={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
            </div>
            <input type="url" value="{{ $shareUrl }}" readonly data-share-link aria-label="Post link" hidden>
            <p class="community-post__share-status" role="status"></p>
        </div>
    </section>
</div>
