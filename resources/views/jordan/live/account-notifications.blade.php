@if($records->isEmpty())
    <p class="empty">You have no notifications.</p>
@else
    <div class="table-scroll" role="region" aria-label="Notifications" tabindex="0">
        <table class="data-table account-transactions account-mobile-table">
            <caption class="sr-only">Notifications</caption>
            <thead>
                <tr>
                    <th scope="col">Notification</th>
                    <th scope="col">Received</th>
                    <th scope="col">Status</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $row)
                    <tr>
                        <td class="account-transactions__reference account-mobile-table__wide">
                            <strong>{{ $row->title }}</strong>
                            @if($row->message)
                                <div class="muted">{{ $row->message }}</div>
                            @endif
                        </td>
                        <td data-label="Received">
                            @if($row->created_at)
                                <time datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->format('d M Y, H:i') }}</time>
                            @else
                                —
                            @endif
                        </td>
                        <td data-label="Status"><span class="record-summary__status {{ $row->read_at ? 'record-summary__status--neutral' : '' }}">{{ $row->read_at ? 'Read' : 'Unread' }}</span></td>
                        <td class="account-mobile-table__action">
                            @if($row->action_url || !$row->read_at)
                                <form method="post" action="{{ route('account.notification.open', $row->id) }}">
                                    @csrf
                                    <button class="btn secondary">{{ $row->action_url ? 'Open' : 'Mark as read' }}</button>
                                </form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@include('jordan.live.pager')
