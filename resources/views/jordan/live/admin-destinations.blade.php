<section class="ad-dest" aria-label="Manage destinations">
    <form class="ad-dest__filters" method="get" action="{{ route('admin','destinations') }}">
        @foreach(request()->only('from','to') as $name=>$value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <input type="search" name="q" aria-label="Search destinations" placeholder="Search destinations…" value="{{ request('q') }}" maxlength="100">
        <select name="status" aria-label="Destination status">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status')==='active')>Active</option>
            <option value="inactive" @selected(request('status')==='inactive')>Inactive</option>
        </select>
        <button class="btn secondary">Search</button>
        <button type="button" class="btn" data-destination-open="destination-new">+ Add destination</button>
    </form>
    <div class="ad-dest__grid">
        @forelse($records as $row)
            <article class="ad-dest__card">
                <img src="{{ asset(($row->media->firstWhere('is_primary', true) ?? $row->media->first())?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy" width="480" height="270">
                <div class="ad-dest__body">
                    <div class="ad-dest__info">
                        <h2>{{ $row->name }}</h2>
                        <strong class="ad-dest__price" aria-label="Entry fee">
                            {{ $row->entry_fee === null ? '—' : number_format($row->entry_fee, 3).' JOD' }}
                        </strong>
                        <div class="ad-dest__location">
                            <span>{{ $row->governorate }}, Jordan</span>
                            <span @class(['ad-dest__active'=>$row->is_active])>{{ $row->is_active ? 'Active' : 'Inactive' }}</span>
                        </div>
                        <span class="ad-dest__quantity">{{ number_format($row->services_count) }} {{ Str::plural('service',$row->services_count) }}</span>
                    </div>
                    <div class="ad-dest__actions">
                        @if($row->is_active)
                            <a href="{{ route('destinations',$row) }}" aria-label="View {{ $row->name }}" title="View destination">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                            </a>
                        @endif
                        <button type="button" data-destination-open="destination-{{ $row->id }}" aria-label="Edit {{ $row->name }}" title="Edit destination">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6 4 4M4 20l4-.8L20 7a2.8 2.8 0 0 0-4-4L4.8 15Z"/></svg>
                        </button>
                        <form method="post" action="{{ route('admin.save',['archivedestination',$row->id]) }}" data-destination-delete="{{ $row->name }}">
                            @csrf
                            <button type="submit" aria-label="Delete {{ $row->name }}" title="Delete destination">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            </article>
        @empty
            <div class="cm-empty ad-dest__empty">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                <h2>{{ request()->filled('q') || request()->filled('status') ? 'No matching destinations' : 'No destinations in this period' }}</h2>
                @if(request()->filled('q') || request()->filled('status'))
                    <p>Try another search or clear the filters.</p>
                    <a href="{{ route('admin',['tab'=>'destinations'] + request()->only('from','to')) }}">Clear filters</a>
                @else
                    <p>Choose a different period or add a destination.</p>
                @endif
            </div>
        @endforelse
    </div>
    @include('jordan.live.pager')
    @foreach(collect([null])->concat($records->items()) as $row)
        <dialog class="ad-dest__dialog" id="destination-{{ $row?->id ?? 'new' }}" aria-labelledby="destination-title-{{ $row?->id ?? 'new' }}">
            <div class="ad-dest__line">
                <h2 id="destination-title-{{ $row?->id ?? 'new' }}">{{ $row ? 'Edit '.$row->name : 'Add destination' }}</h2>
                <button type="button" data-destination-close aria-label="Close">×</button>
            </div>
            @include('jordan.live.admin-form')
        </dialog>
    @endforeach
</section>
