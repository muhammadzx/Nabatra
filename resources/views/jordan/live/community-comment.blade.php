@php
    $depth = $depth ?? 1;
@endphp
<article class="community-comments__comment @if($depth === 1) community-comments__comment--root @endif" tabindex="-1">
    <span class="community-post__avatar community-comments__avatar" aria-hidden="true">{{ mb_substr($comment->user->first_name, 0, 1) }}</span>
    <div class="community-comments__bubble">
        @if($comment->user->status === 'active')
            <a class="community-comments__author" href="{{ route('community.profile', $comment->user) }}">{{ $comment->user->first_name }} {{ $comment->user->last_name }}</a>
        @else
            <strong>{{ $comment->user->first_name }} {{ $comment->user->last_name }}</strong>
        @endif
        @php
            $mentionMatch = $comment->parent_id && preg_match('/^@[^:]{1,120}: ?/', $comment->content, $mentionParts)
                ? $mentionParts[0]
                : null;
            $displayContent = $mentionMatch
                ? substr($comment->content, strlen($mentionMatch))
                : $comment->content;
        @endphp
        @if($mentionMatch)<span class="community-comments__mention" dir="ltr">{{ rtrim($mentionMatch) }}</span>@endif
        <p class="post-text" dir="auto">{{ $displayContent }}</p>
    </div>
    <div class="community-comments__meta">
        <time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time>
    </div>
    <div class="community-comments__actions">
        @auth
        <form method="POST" action="{{ route('community.react', $comment) }}" data-community-reaction>
            @csrf
            <button class="community-comments__icon-action" type="submit" aria-label="Mark comment helpful">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10v11H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3Zm0 0 5-8c1.5 0 2.5 1 2 3l-1 5h5.5a2.5 2.5 0 0 1 2.4 3.2l-1.7 6A2.5 2.5 0 0 1 16.8 21H7"/></svg>
                <span data-post-helpful>{{ $comment->helpful }}</span>
            </button>
            <p class="error-msg" role="alert" hidden></p>
        </form>
        @if($canReply)
            <button class="community-comments__icon-action" type="button" data-comment-reply="{{ route('community.store', $comment) }}" data-reply-author="{{ $comment->user->first_name }} {{ $comment->user->last_name }}" data-reply-thread="replies-{{ $comment->id }}" aria-label="Reply to comment">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9.2 9.2 0 0 1-4-.9L3 21l1.5-4.2a8 8 0 1 1 16.5-5.3Z"/></svg>
                <span>Reply</span>
            </button>
        @endif
        @endauth
        @if($depth === 1)
            @php
                $countDescendants = function ($item) use (&$countDescendants) {
                    return $item->replies->sum(fn ($child) => 1 + $countDescendants($child));
                };
                $replyCount = $countDescendants($comment);
            @endphp
            <button class="community-comments__toggle-replies" type="button" data-toggle-comment-replies aria-controls="replies-{{ $comment->id }}" aria-expanded="false" data-reply-count="{{ $replyCount }}" @disabled($replyCount === 0)>
                {{ $replyCount ? 'Show '.$replyCount.' '.Str::plural('reply', $replyCount) : 'No replies yet' }}
            </button>
        @endif
    </div>
    @if($canReply)
        <div class="community-comments__replies" id="replies-{{ $comment->id }}" @if($depth === 1) hidden @endif>
            @foreach($comment->replies as $nested)
                @include('jordan.live.community-comment', ['comment' => $nested, 'canReply' => $depth < 4, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</article>
