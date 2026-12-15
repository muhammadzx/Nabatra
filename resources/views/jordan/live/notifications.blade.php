<form method="POST" action="{{ route('account.read') }}">@csrf<button class="btn secondary">Mark all read</button></form>
<div class="account-record-grid">
    @forelse($records as $row)
        <article class="panel">
            @include('jordan.live.record-summary', [
                'title' => $row->title,
                'status' => $row->read_at ? null : 'Unread',
                'facts' => ['Received' => $row->created_at?->format('d M Y, H:i')],
            ])
            <p>{{ $row->message }}</p>
            @if($row->action_url || !$row->read_at)
                <form method="post" action="{{ route('account.notification.open', $row->id) }}">
                    @csrf
                    <button class="btn secondary">{{ $row->action_url ? 'Open' : 'Mark as read' }}</button>
                </form>
            @endif
        </article>
    @empty
        <p class="empty">You have no notifications.</p>
    @endforelse
</div>
@include('jordan.live.pager')
