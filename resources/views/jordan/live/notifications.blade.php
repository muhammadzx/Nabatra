<form method="POST" action="{{ route('account.read') }}">@csrf<button class="btn secondary">Mark all read</button></form>
@forelse($records as $row)<article class="panel"><h2>{{ $row->title }}</h2><p>{{ $row->message }}</p>
    @unless($row->read_at)<span class="badge">Unread</span>@endunless
    @if($row->action_url)<a class="text-link" href="{{ $row->action_url }}">Open</a>@endif
</article>@empty<p class="empty">You have no notifications.</p>@endforelse
@include('jordan.live.pager')
