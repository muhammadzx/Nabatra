<section class="ac-manage" aria-label="Manage services">
    <div class="ac-stats">
        @foreach($stats as $label=>$value)
            <article>{{ $label }}<strong>{{ number_format($value) }}</strong></article>
        @endforeach
    </div>
    <div class="ac-post as-panel">
        <form class="as-filters" method="get" action="{{ route('admin','services') }}">
            @foreach(request()->only('from','to') as $name=>$value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <input type="search" name="q" aria-label="Search services" placeholder="Search services or providers…" value="{{ request('q') }}" maxlength="100">
            <select name="type" aria-label="Service type">
                <option value="">All types</option>
                @foreach($serviceTypes as $type)<option value="{{ $type }}" @selected(request('type')===$type)>{{ ucfirst($type) }}</option>@endforeach
            </select>
            <select name="destination" aria-label="Destination">
                <option value="">All destinations</option>
                @foreach($destinations as $place)<option value="{{ $place->id }}" @selected(request('destination')==$place->id)>{{ $place->name }}</option>@endforeach
            </select>
            <select name="status" aria-label="Service status">
                <option value="">All statuses</option>
                @foreach(['active','inactive'] as $state)<option value="{{ $state }}" @selected(request('status')===$state)>{{ ucfirst($state) }}</option>@endforeach
            </select>
            <button class="btn secondary">Search</button>
        </form>
        <table class="as-table">
            <thead><tr><th scope="col">Service</th><th scope="col">Type</th><th scope="col">Price</th><th scope="col">Rating</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse($records as $row)
                    @php($image = $row->media->firstWhere('is_primary',true) ?? $row->media->first())
                    @php($active = $row->status==='active')
                    <tr>
                        <td class="as-service"><img src="{{ asset($image?->image_path ?? 'jordan/assets/terrain.webp') }}" width="48" height="48" alt="" loading="lazy"><div><strong>{{ $row->name }}</strong><small>{{ $row->provider?->business_name }}</small></div></td>
                        <td data-label="Type">{{ ucfirst($row->service_type) }}</td>
                        <td data-label="Price">{{ number_format($row->price,3) }} JOD</td>
                        <td data-label="Rating" class="as-rating">{{ $row->published_reviews_avg_rating === null ? '—' : number_format($row->published_reviews_avg_rating,1).' ★' }}</td>
                        <td data-label="Status" @class(['as-active'=>$active,'as-inactive'=>!$active])>{{ ucfirst($row->status) }}</td>
                        <td class="as-actions">
                            <button type="button" class="as-trigger" popovertarget="service-actions-{{ $row->id }}" aria-label="Actions for {{ $row->name }}">⋯</button>
                                <div class="as-menu" id="service-actions-{{ $row->id }}" popover>
                                    @if($active)<a href="{{ route('marketplace',$row) }}">View service ↗</a>@endif
                                    <form method="post" action="{{ route('admin.save',['services',$row->id]) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ $active ? 'inactive' : 'active' }}">
                                        <button type="submit">{{ $active ? 'Deactivate service' : 'Activate service' }}</button>
                                    </form>
                                </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No services match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="as-count">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ number_format($records->total()) }} services</p>
        @include('jordan.live.pager')
    </div>
</section>
