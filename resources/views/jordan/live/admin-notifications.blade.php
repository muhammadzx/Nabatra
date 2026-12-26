@php($unreadOnly = request()->boolean('unread'))
<section class="ac-post an-inbox" aria-label="Admin notifications">
    <nav class="ab-group an-tabs" aria-label="Notification filter">
        <a href="{{ route('admin',['tab'=>'notifications'] + request()->only('from','to')) }}" @unless($unreadOnly) aria-current="page" @endunless>All notifications</a>
        <a href="{{ route('admin',['tab'=>'notifications','unread'=>1] + request()->only('from','to')) }}" @if($unreadOnly) aria-current="page" @endif>Unread ({{ number_format($unread) }})</a>
    </nav>
    @forelse($records->groupBy(fn ($row) => $row->created_at?->toDateString() ?? '') as $day=>$items)
        @php($date = $items->first()->created_at)
        <section class="an-day">
            <h2>{{ !$date ? 'Date unavailable' : ($date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('M j, Y'))) }}</h2>
            @foreach($items as $row)
                @php($icon = match($row->type) {
                    'booking' => 'M4 5h16v15H4zM4 9h16M8 3v4m8-4v4m-7 7 2 2 4-4',
                    'payment','finance','settlement' => 'M4 5h14v14H4zM4 9h14m-4 4h6v4h-6z',
                    'review' => 'm12 3 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z',
                    default => 'M18 8a6 6 0 0 0-12 0c0 7-2 7-2 9h16c0-2-2-2-2-9m-8 12a2 2 0 0 0 4 0',
                })
                <article @class(['an-row','an-unread'=>!$row->read_at])>
                    <span class="an-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                    <div class="an-copy">
                        <h3>{{ $row->title }}</h3>
                        <p>{{ $row->message }}</p>
                        @if($row->created_at)
                            <time datetime="{{ $row->created_at->toIso8601String() }}" title="{{ $row->created_at->format('d M Y, H:i') }}">{{ $row->created_at->isToday() ? $row->created_at->diffForHumans() : $row->created_at->format('g:i A') }}</time>
                        @endif
                    </div>
                    @unless($row->read_at)<span class="an-dot" role="img" aria-label="Unread"></span>@endunless
                    @if($row->action_url || !$row->read_at)
                        <form method="post" action="{{ route('account.notification.open',$row->id) }}">
                            @csrf
                            <button type="submit" aria-label="{{ $row->action_url ? 'Open '.$row->title : 'Mark as read' }}" title="{{ $row->action_url ? 'Open notification' : 'Mark as read' }}">{{ $row->action_url ? '›' : '✓' }}</button>
                        </form>
                    @endif
                </article>
            @endforeach
        </section>
    @empty
        <p class="empty">{{ $unreadOnly ? 'No unread notifications in this period.' : 'No notifications in this period.' }}</p>
    @endforelse
    @include('jordan.live.pager')
</section>
