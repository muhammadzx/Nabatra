@forelse($items as $item)
    <form method="post" action="{{ route('account.notification.open', $item->id) }}">
        @csrf
        <button type="submit" @disabled($item->read_at && !$item->action_url)>
            @unless($item->read_at)<span class="inbox-dot"><span class="sr-only">Unread</span></span>@endunless
            <strong dir="auto">{{ $item->title }}</strong>
            <span dir="auto">{{ $item->message }}</span>
            <time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->diffForHumans() }}</time>
        </button>
    </form>
@empty
    <p>You have no notifications.</p>
@endforelse
