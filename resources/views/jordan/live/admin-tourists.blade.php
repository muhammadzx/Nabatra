<div class="tourist-admin" dir="ltr">
    <div class="ta-stats">
        @foreach(['Total tourists'=>$totals->sum(), 'Active accounts'=>$totals->get('active',0), 'Suspended accounts'=>$totals->get('suspended',0)] as $label=>$count)
            <div class="ta-card">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 5 0 0 1 12-4"/>
                    @if($loop->first)<path d="M16 4a4 4 0 0 1 0 7m1 3q5 1 5 7m-6 0q0-4-2-6"/>
                    @elseif($loop->last)<path d="m16 15 6 6m0-6-6 6"/>
                    @else<path d="m15 10 2 2 5-6"/>@endif
                </svg>
                <span>{{ $label }}</span><strong>{{ number_format($count) }}</strong>
            </div>
        @endforeach
    </div>
    <section class="ta-card">
        <div class="ta-top">
            <h2>Tourist growth</h2>
        </div>
        <div class="ta-plot"><canvas role="img" data-growth="{{ json_encode($growth) }}" aria-label="Monthly tourist registrations"></canvas></div>
    </section>
    <section class="ta-card">
        <h2>All tourists</h2>
        <form class="ta-search" action="{{ route('admin','users') }}" method="GET">
        @foreach(request()->only('from','to') as $field=>$value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
            <label><input type="search" name="q" aria-label="Search name or email" placeholder="Search name or email" maxlength="100" value="{{ $filters['q'] ?? '' }}">
                <button type="submit" aria-label="Search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button>
            </label>
            <select name="status" aria-label="Filter by account status">
                <option value="">All statuses</option>
                @foreach(['active','suspended','inactive'] as $state)
                    <option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ ucfirst($state) }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Sort by join date">
                <option value="newest">Newest first</option><option value="oldest" @selected(($filters['sort'] ?? '')==='oldest')>Oldest first</option>
            </select>
        </form>
        <div class="ta-row ta-head"><span>Tourist</span><span>Joined</span><span>Bookings</span><span>Status</span></div>
        @forelse($records as $row)
            @php($name = trim($row->first_name.' '.$row->last_name))
            <div class="ta-row">
                <div class="ta-user">
                    <span class="ta-photo">
                        @if($row->profile_image)<img src="{{ url('/storage/'.ltrim($row->profile_image,'/')) }}" alt="">
                        @else{{ mb_strtoupper(mb_substr($row->first_name,0,1).mb_substr($row->last_name ?? '',0,1)) }}@endif
                    </span>
                    <div><strong dir="auto">{{ $name }}</strong><span>{{ $row->email }}</span></div>
                </div>
                <span><small>Joined </small>{{ $row->created_at?->format('M j, Y') ?? '—' }}</span>
                <span><small>Bookings </small>{{ $row->bookings_count }}</span>
                <span class="ta-{{ $row->status }}">{{ ucfirst($row->status) }}</span>
                <button type="button" class="ta-action" aria-label="Manage {{ $name }}" aria-haspopup="dialog"
                    data-action="{{ route('admin.save',['users',$row]) }}" data-name="{{ $name }}" data-status="{{ $row->status }}">•••</button>
            </div>
        @empty
            <p>No tourists match these filters. <a href="{{ route('admin','users') }}">Clear filters</a></p>
        @endforelse
        <div class="ta-range">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ number_format($records->total()) }}</div>
        @include('jordan.live.pager')
    </section>
    <dialog class="ta-dialog" aria-labelledby="ta-title">
        <h2 id="ta-title">Manage tourist</h2>
        <p data-account-name></p>
        <form method="POST">
            @csrf
            <label>Account status<select name="status">
                @foreach(['active','suspended','inactive'] as $state)<option value="{{ $state }}">{{ ucfirst($state) }}</option>@endforeach
            </select></label>
            <div><button type="button" class="btn secondary" data-cancel>Cancel</button><button class="btn" disabled>Save status</button></div>
        </form>
    </dialog>
</div>
