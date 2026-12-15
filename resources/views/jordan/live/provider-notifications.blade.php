<section class="provider-services-page provider-inbox">
    <div class="provider-services__heading">
        <div>
            <h1>Notifications</h1>
            <p data-inbox-count>{{ $unread }} unread {{ Str::plural('notification', $unread) }}</p>
        </div>
        <form action="{{ route('account.read') }}" method="post">
            @csrf
            <button class="btn secondary" data-inbox-read @disabled(!$unread)>Mark all as read</button>
        </form>
    </div>
    <nav class="inbox-filters" aria-label="Filter notifications">
        @foreach($filters as $key)
            <a href="{{ route('provider', ['notifications', 'filter' => $key]) }}" @if($key === $filter) aria-current="page" @endif>{{ ucfirst($key) }}</a>
        @endforeach
    </nav>
    <div class="inbox-list">
        @forelse($records as $item)
            <form method="post" action="{{ route('account.notification.open', $item->id) }}">
                @csrf
                <button type="submit" @class(['inbox-row','is-unread'=>!$item->read_at]) @disabled($item->read_at && !$item->action_url)>
                    <span class="inbox-symbol" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">
                            @switch($item->category)
                                @case('bookings')
                                    <path d="M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-11 5 2 2 4-4"/>
                                    @break
                                @case('payments')
                                    <path d="M20 7V4H5a2 2 0 0 0 0 4h15v13H5a2 2 0 0 1-2-2V6m18 6h-6v5h6z"/>
                                    @break
                                @case('reviews')
                                    <path d="m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z"/>
                                    @break
                                @default
                                    <path d="M12 2 3 6v6c0 5 5 9 9 10 4-1 9-5 9-10V6Z M8 12l3 3 5-6"/>
                            @endswitch
                        </svg>
                    </span>
                    <span class="inbox-copy">
                        <strong dir="auto">{{ $item->title }}</strong>
                        <span dir="auto">{{ $item->message }}</span>
                        <time datetime="{{ $item->created_at->toIso8601String() }}" title="{{ $item->created_at->format('M j, Y H:i') }}">{{ $item->created_at->diffForHumans() }}</time>
                    </span>
                    @unless($item->read_at)<span class="inbox-dot"><span class="sr-only">Unread</span></span>@endunless
                </button>
            </form>
        @empty
            <p class="empty">{{ $filter === 'all' ? 'You have no notifications.' : 'No notifications match this filter.' }}</p>
        @endforelse
    </div>
    @include('jordan.live.pager')
</section>
