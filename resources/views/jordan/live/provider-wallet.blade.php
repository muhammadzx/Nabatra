@push('head')
<link rel="stylesheet" href="{{ asset('jordan/provider-wallet.css') }}?v={{ filemtime(public_path('jordan/provider-wallet.css')) }}">
@endpush
<section class="provider-services-page partner-wallet">
    <div class="provider-services__heading"><h1>Wallet &amp; Settlements</h1></div>
    <div class="pw-card pw-balance">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15v14H5a2 2 0 0 1-2-2V5"/><path d="M21 12h-5v4h5z"/></svg>
        Available balance
        <strong>{{ $wallet['Settled earnings'] }}</strong>
        <div class="pw-pair">
            <div>Pending settlement<strong>{{ $wallet['Pending earnings'] }}</strong></div>
            <div>Total settled earnings<strong>{{ $wallet['Total settled earnings'] }}</strong></div>
        </div>
        @foreach(['Frozen earnings','Outstanding penalties'] as $key)
            @if($wallet[$key] !== 'JOD 0.000')<div class="pw-note">{{ $key }} · {{ $wallet[$key] }}</div>@endif
        @endforeach
    </div>
    <div class="pw-pair">
        <div class="pw-card">Platform commissions<strong>{{ $wallet['Platform commission'] }}</strong>All time</div>
        <div class="pw-card">Next eligible settlement
            @if($next)
                <strong>JOD {{ number_format($next->eligible, 3) }}</strong>
                {{ \Illuminate\Support\Carbon::parse($next->due_day)->format('F j, Y') }} · Before outstanding deductions
            @else
                <strong>—</strong>No completed bookings awaiting settlement
            @endif
        </div>
    </div>
    <div class="pw-card">
        <div class="pw-tools">
            <nav aria-label="Wallet activity">
                @foreach(['transactions','settlements'] as $view)
                    <a href="{{ route('provider', ['wallet','view'=>$view]) }}" @if($settlements === ($view === 'settlements')) aria-current="page" @endif>{{ ucfirst($view) }}</a>
                @endforeach
            </nav>
            <form method="get" action="{{ route('provider','wallet') }}">
                <input type="hidden" name="view" value="{{ $settlements ? 'settlements' : 'transactions' }}">
                <select name="filter" aria-label="Filter wallet activity" onchange="this.form.requestSubmit()">
                    <option value="">{{ $settlements ? 'All statuses' : 'All transactions' }}</option>
                    @foreach($options as $option)
                        <option value="{{ $option }}" @selected($option === $filter)>{{ str($option)->headline() }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn">Apply</button></noscript>
            </form>
        </div>
        @forelse($records as $row)
            @php
                $booking = $settlements ? $row : $row->booking;
                $type = $settlements ? 'settlement' : $row->transaction_type;
                $status = $settlements ? $row->settlement_status : $row->status;
                $amount = $settlements ? $row->net_amount : $row->amount;
                $date = $settlements ? $row->settlement_due_at : $row->created_at;
                $direction = match (true) {
                    $settlements, $amount == 0, in_array($status, ['failed','rejected']) => '',
                    $row->source_party === 'provider', $type === 'platform_commission' => 'debit',
                    $row->beneficiary_party === 'provider' => 'credit',
                    default => '',
                };
            @endphp
            <a class="pw-line {{ $direction }}" href="{{ route('checkout', $booking) }}">
                <span class="pw-icon" aria-hidden="true">{{ $type === 'refund_adjustment' ? '↶' : ($direction === 'credit' ? '↙' : ($direction === 'debit' ? '↗' : '›')) }}</span>
                <span><b>{{ $settlements ? $row->service_name : str($type)->headline() }}</b>
                    <small>{{ $booking->booking_number }} · {{ $settlements ? 'Due ' : '' }}{{ $date?->format('M j, Y') ?? '—' }}</small>
                    @if($type === 'refund_adjustment')<small>{{ str($row->source_party)->headline() }} adjustment</small>@endif
                </span>
                <span class="pw-value"><b>{{ $amount === null ? '—' : ($direction === 'credit' ? '+' : ($direction === 'debit' ? '−' : '')).'JOD '.number_format($amount,3) }}</b>
                    <small>{{ str($status)->headline() }}</small>
                </span>
            </a>
        @empty
            <p>No {{ $settlements ? 'settlements' : 'transactions' }} to show.</p>
        @endforelse
        @include('jordan.live.pager')
    </div>
    <div class="pw-card">
        <h2>Settlement process</h2>
        <ol class="pw-steps">
            <li><span>✓</span>Completed</li><li><span>2</span>30-day period</li><li><span>3</span>Settled</li>
        </ol>
        Earnings become eligible 30 days after the service ends, or 30 days after the trip ends for trip bookings. Open objections freeze settlement. Outstanding deductions reduce the available balance at settlement.
    </div>
</section>
