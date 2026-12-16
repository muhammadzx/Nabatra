@php($colors = ['completed'=>'#92b58d','confirmed'=>'#d9a775','cancelled'=>'#db8876','pending'=>'#809dae','paid'=>'#af9dc8','failed'=>'#b76b74'])
@php($peak = max(1, collect($bookingBars)->map(fn ($counts) => array_sum($counts))->max() ?? 0))
@php($orders = request('listing') === 'orders')
<section class="ac-manage ab-admin" aria-label="Manage bookings">
    <div class="ac-stats ab-stats">
        @foreach($stats as $label=>$value)
            <article>{{ $label }}<strong style="color:{{ $colors[strtolower($label)] ?? 'inherit' }}">{{ number_format($value) }}</strong></article>
        @endforeach
    </div>
    <section class="ac-post">
        <div class="ac-author">
            <h2>Booking performance</h2>
            <div class="ab-group" aria-label="Group chart by">
                @foreach(['month'=>'Monthly','week'=>'Weekly'] as $key=>$label)
                    <a href="{{ route('admin',['tab'=>'bookings','group'=>$key] + request()->only('q','type','status','from','to','listing')) }}" @if($bookingGroup===$key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="ab-legend">
            @foreach($bookingStatuses as $state)
                @if(in_array($state,['completed','confirmed','cancelled','pending'],true) || collect($bookingBars)->contains(fn ($bucket) => !empty($bucket[$state])))
                    <span><i style="background:{{ $colors[$state] }}"></i>{{ ucfirst($state) }}</span>
                @endif
            @endforeach
        </div>
        <div class="ab-chart" tabindex="0" aria-label="Bookings by creation date and status">
            <div class="ab-bars" style="--booking-columns:{{ max(1,count($bookingBars)) }}">
                @foreach($bookingBars as $date=>$counts)
                    @php($label = \Carbon\Carbon::parse(strlen($date)===7 ? $date.'-01' : $date)->format(strlen($date)===7 ? 'M Y' : 'M j, Y'))
                    @php($description = collect($counts)->map(fn($count,$state)=>ucfirst($state).' '.$count)->implode(', '))
                    <div class="ab-column">
                        <div class="ab-stack" tabindex="0" role="img" title="{{ $label }} · {{ $description ?: '0 bookings' }}" aria-label="{{ $label }} · {{ $description ?: '0 bookings' }}">
                            @foreach($bookingStatuses as $state)
                                @if(!empty($counts[$state]))<span style="height:{{ 100*$counts[$state]/$peak }}%;background:{{ $colors[$state] }}"></span>@endif
                            @endforeach
                        </div>
                        <small>{{ $label }}</small>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="ac-post">
        <div class="ac-author">
            <h2>{{ $orders ? 'Booking orders' : 'All bookings' }}</h2>
            <nav class="ab-group" aria-label="Booking records">
                @foreach(['bookings'=>'Bookings','orders'=>'Orders'] as $key=>$label)
                    <a href="{{ route('admin',['tab'=>'bookings','listing'=>$key] + request()->only('from','to','group')) }}" @if(request('listing','bookings')===$key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <form class="as-filters ab-filters" method="get" action="{{ route('admin','bookings') }}">
            @foreach(request()->only('from','to','group','listing') as $name=>$value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <input type="search" name="q" aria-label="Search bookings" placeholder="Booking ID, tourist or service…" value="{{ request('q') }}" maxlength="100">
            <select name="status" aria-label="Booking status">
                <option value="">All statuses</option>
                @foreach($bookingStatuses as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>@endforeach
            </select>
            @unless($orders)
            <select name="type" aria-label="Service type">
                <option value="">All service types</option>
                @foreach($serviceTypes as $type)<option value="{{ $type }}" @selected(request('type')===$type)>{{ ucfirst($type) }}</option>@endforeach
            </select>
            @endunless
            <button class="btn secondary">Search</button>
        </form>
        <table class="as-table ab-table">
            <thead><tr><th scope="col">Booking</th><th scope="col">Tourist / Service</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Details</span></th></tr></thead>
            <tbody>
                @forelse($records as $row)
                    <tr>
                        <td class="ab-ref">{{ $orders ? ($row->invoice_number ?? $row->booking_number) : $row->booking_number }}</td>
                        <td><strong>{{ trim($row->user?->first_name.' '.$row->user?->last_name) ?: 'Guest' }}</strong><small>{{ $row->service_name }}</small></td>
                        <td data-label="Amount">{{ number_format($row->total_price,3) }} JOD</td>
                        <td data-label="Status" style="color:{{ $colors[$row->status] ?? 'inherit' }}">{{ ucfirst($row->status) }}</td>
                        <td><a href="{{ route('checkout',['booking'=>$row] + ($orders ? ['view'=>'invoice'] : [])) }}" aria-label="View booking {{ $row->booking_number }}">View ›</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No bookings match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="as-count">Showing {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} of {{ number_format($records->total()) }} {{ $orders ? 'orders' : 'bookings' }}</p>
        @include('jordan.live.pager')
    </section>
</section>
