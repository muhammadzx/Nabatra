@php($money = fn ($amount) => number_format($amount,3).' JOD')
@php($max = max(1,max($distribution)))
<section class="ac-manage af-page" aria-label="Financials">
    <div class="ac-stats af-stats">
        @foreach($stats as $label=>$value)
            <article>{{ $label }}<strong>{{ $money($value) }}</strong></article>
        @endforeach
    </div>
    <section class="ac-post">
        <h2>Financial performance</h2>
        <div class="af-chart">
            <canvas data-finance-chart data-labels="{{ json_encode($dates) }}" data-series="{{ json_encode($series) }}" role="img" aria-label="Commission revenue and refunds and compensation by period"></canvas>
        </div>
    </section>
    <section class="ac-post">
        <h2>Commission by service type</h2>
        <div class="af-distribution">
            @foreach($distribution as $label=>$amount)
                <div class="af-row">
                    <span>{{ $label }}</span><strong>{{ $money($amount) }}</strong>
                    <div class="af-track" aria-hidden="true"><i style="width:{{ 100*$amount/$max }}%"></i></div>
                </div>
            @endforeach
        </div>
    </section>
    <section class="ac-post">
        <nav class="ab-group af-tabs" aria-label="Financial records">
            @foreach(['transactions'=>'Transactions','settlements'=>'Settlements','commissions'=>'Commissions'] as $key=>$label)
                <a href="{{ route('admin',['tab'=>'payments','section'=>$key] + request()->only('from','to')) }}" @if($section===$key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <table class="as-table af-table">
            <thead><tr>
                <th scope="col">{{ $section==='settlements' ? 'Service' : 'Transaction' }}</th><th scope="col">Booking</th>
                @if($section==='commissions')<th scope="col">Rate</th>@endif
                <th scope="col">Amount</th><th scope="col">Status</th>
            </tr></thead>
            <tbody>
                @forelse($records as $row)
                    @php($booking = $section==='settlements' ? $row : $row->booking)
                    @php($reversal = $row->transaction_type==='refund_adjustment' && $row->source_party==='platform')
                    @php($kind = $reversal ? 'Commission reversal' : Str::headline($row->transaction_type ?? ''))
                    <tr>
                        <td><strong>{{ $section==='settlements' ? $row->service_name : $kind }}</strong><small>{{ $row->created_at?->format('M j, Y') }}</small></td>
                        <td data-label="Booking">@if($booking)<a href="{{ route('checkout',$booking) }}">{{ $booking->booking_number }}</a>@else—@endif</td>
                        @if($section==='commissions')<td data-label="Rate">{{ $booking?->commission_rate === null ? '—' : rtrim(rtrim($booking->commission_rate,'0'),'.').'%' }}</td>@endif
                        <td data-label="Amount" @class(['as-inactive'=>$reversal,'as-active'=>$row->transaction_type==='platform_commission'])>{{ $reversal ? '−' : '' }}{{ $money($section==='settlements' ? $row->net_amount : $row->amount) }}</td>
                        <td data-label="Status">{{ Str::headline($section==='settlements' ? $row->settlement_status : $row->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $section==='commissions' ? 5 : 4 }}">No records in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('jordan.live.pager')
    </section>
</section>
