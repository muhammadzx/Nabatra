@php
    $report = \App\View\AdminOverview::metrics($period);
    $money = $report['money'];
    $total = $report['statuses']->sum();
    $revenue = array_sum($report['series'][0]);
    $colors = ['completed'=>'#94b490','confirmed'=>'#dba879','cancelled'=>'#d4816c','pending'=>'#809daa'];
    $states = collect(array_fill_keys(array_keys($colors), 0))->merge($report['statuses']);
    $attention = [
        ['Provider applications', 'applications', 'pending', $counts['Pending applications']],
        ['Open objections', 'objections', 'submitted', $counts['Open objections']],
        ['Pending settlements', 'settlements', 'pending', $report['settlements']],
    ];
@endphp
<div class="ao" data-overview dir="ltr">
    <div class="ao-stats">
        @foreach(['Total tourists'=>number_format($report['tourists']), 'Active providers'=>number_format($report['providers']), 'Bookings'=>number_format($total), 'Gross commissions'=>$money($revenue)] as $label=>$value)
            <div class="ao-card"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
        @endforeach
    </div>
    <div class="ao-pair">
        <section class="ao-card">
            <div class="ao-line"><h2>Platform performance</h2>
                <div class="ao-tabs" role="group" aria-label="Performance metric">
                    @foreach(['Revenue','Bookings','New users'] as $index=>$name)
                        <button type="button" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}" data-series="{{ json_encode($report['series'][$index]) }}">{{ $name }}</button>
                    @endforeach
                </div>
            </div>
            <strong class="ao-amount" aria-live="polite">{{ $money($revenue) }}</strong>
            <div class="ao-plot"><canvas data-periods="{{ json_encode($report['labels']) }}" role="img" aria-label="Gross commissions"></canvas></div>
        </section>
        <section class="ao-card ao-tasks">
            <h2>Needs attention</h2>
            @foreach($attention as [$label,$section,$state,$count])
                <a href="{{ route('admin', ['tab'=>$section,'status'=>$state] + request()->only('from','to')) }}"><span>{{ $label }}</span><b>{{ number_format($count) }} <span aria-hidden="true">›</span></b></a>
            @endforeach
        </section>
    </div>
    <div class="ao-three">
        <section class="ao-card">
            <h2>Booking status</h2>
            <div class="ao-status">
                <div class="ao-ring"><canvas aria-hidden="true"></canvas><strong>{{ number_format($total) }}</strong></div>
                <div class="ao-legend">
                    @foreach($states as $state=>$number)
                        <div style="--dot:{{ $colors[$state] ?? '#b39ac7' }}" data-quantity="{{ $number }}">{{ str($state)->headline() }} <b>{{ $number }}</b></div>
                    @endforeach
                </div>
            </div>
        </section>
        <section class="ao-card">
            <h2>Popular destinations</h2>
            @forelse($report['places'] as $place)
                <div class="ao-bar"><span title="{{ $place->name }}">{{ $place->name }}</span><i><em style="width:{{ 100*$place->total/$report['places']->first()->total }}%"></em></i><b>{{ $place->total }}</b></div>
            @empty
                <p>No destinations booked in this period.</p>
            @endforelse
        </section>
        <section class="ao-card ao-finance">
            <h2>Financial summary</h2>
            @foreach(['Payments'=>$report['payments'],'Refunds'=>$report['refunds'],'Gross commissions'=>$revenue] as $label=>$value)
                <div class="ao-line"><span>{{ $label }}</span><b>{{ $money($value) }}</b></div>
            @endforeach
        </section>
    </div>
    <section class="ao-card">
        <div class="ao-line"><h2>Recent bookings</h2><a href="{{ route('admin',['tab'=>'bookings'] + request()->only('from','to')) }}">View all ›</a></div>
        @forelse($report['recent'] as $booking)
            <a class="ao-row" href="{{ route('admin',['tab'=>'bookings','q'=>$booking->booking_number] + request()->only('from','to')) }}">
                <span>{{ $booking->booking_number }}</span>
                <b>{{ trim($booking->user?->first_name.' '.$booking->user?->last_name) ?: 'Guest' }}</b>
                <span>{{ $booking->service_name }}</span>
                <time>{{ $booking->created_at->format('M j, Y') }}</time>
                <span style="color:{{ $colors[$booking->status] ?? '#b39ac7' }}">{{ str($booking->status)->headline() }}</span>
            </a>
        @empty
            <p>No bookings in this period.</p>
        @endforelse
    </section>
</div>
