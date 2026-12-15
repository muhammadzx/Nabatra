<form method="POST" action="{{ route('account.read') }}">@csrf<button class="btn secondary">Mark all read</button></form>
<div class="account-record-grid">
    @forelse($records as $row)
        <article class="panel">
            @include('jordan.live.record-summary', [
                'title' => $row->title,
                'status' => $row->read_at ? null : 'Unread',
                'facts' => ['Received' => $row->created_at?->format('d M Y, H:i')],
                'url' => $row->action_url,
                'action' => 'Open',
            ])
            <p>{{ $row->message }}</p>
        </article>
    @empty
        <p class="empty">You have no notifications.</p>
    @endforelse
</div>
@include('jordan.live.pager')
