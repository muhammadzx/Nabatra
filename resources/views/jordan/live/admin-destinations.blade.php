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
                <img src="{{ asset($row->media->first()?->image_path ?? 'jordan/assets/terrain.webp') }}" alt="" loading="lazy" width="480" height="270">
                <div class="ad-dest__body">
                    <h2>{{ $row->name }}</h2>
                    <p>{{ $row->governorate }}, Jordan</p>
                    <div class="ad-dest__line">
                        <span @class(['ad-dest__active'=>$row->is_active])>{{ $row->is_active ? 'Active' : 'Inactive' }}</span>
                        <span>{{ number_format($row->services_count) }} {{ Str::plural('service',$row->services_count) }}</span>
                    </div>
                    <div class="ad-dest__actions">
                        <button type="button" data-destination-open="destination-{{ $row->id }}">Edit destination</button>
                        @if($row->is_active)
                            <a href="{{ route('destinations',$row) }}" aria-label="View {{ $row->name }}">View ↗</a>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <p class="empty">No destinations match these filters.</p>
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
