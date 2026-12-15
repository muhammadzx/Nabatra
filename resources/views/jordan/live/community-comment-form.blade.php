<form class="community-comments__form" data-community-comment method="POST" action="{{ route('community.store', $parent) }}" aria-controls="replies-{{ $parent->id }}">
    @csrf
    <div class="community-comments__reply-context" data-reply-context hidden>
        <span role="status" data-reply-label></span>
        <button class="community-comments__link" type="button" data-cancel-reply aria-label="Cancel reply">×</button>
    </div>
    <label class="sr-only" for="comment-message-{{ $parent->id }}">Write a comment</label>
    <textarea id="comment-message-{{ $parent->id }}" name="content" rows="1" dir="auto" placeholder="Write a comment…" required maxlength="1500"></textarea>
    <button class="btn community-comments__send" type="submit" aria-label="Send comment">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 9.5 14.5M22 2l-7.5 20-5-7.5L2 9.5 22 2Z"/></svg>
    </button>
    <p class="error-msg" role="alert" hidden></p>
</form>
