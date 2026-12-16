@php($statusLabels = ['submitted'=>'Pending','approved'=>'Approved','rejected'=>'Rejected'])
@php($money = fn ($amount) => $amount === null ? '—' : number_format($amount,3).' JOD')
<section class="ac-manage ad-disputes" aria-label="Refunds and disputes">
    <div class="ac-stats ab-stats">
        @foreach($stats as $label=>$value)
            <article>{{ $label }}<strong class="ad-state-{{ strtolower($label) }}">{{ number_format($value) }}</strong></article>
        @endforeach
    </div>
    <section class="ac-post">
        <nav class="ab-group" aria-label="Request status">
            @foreach([''=>'All requests','submitted'=>'Pending ('.$stats['Pending'].')','approved'=>'Approved','rejected'=>'Rejected'] as $key=>$label)
                <a href="{{ route('admin',['tab'=>$tab] + ($key ? ['status'=>$key] : []) + request()->only('from','to')) }}" @if(request('status','')===$key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <table class="as-table af-table">
            <thead><tr><th scope="col">Request</th><th scope="col">Tourist / Service</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Details</span></th></tr></thead>
            <tbody>
                @forelse($records as $row)
                    @php($pending = $row->status==='submitted')
                    @php($status = $statusLabels[$row->status] ?? Str::headline($row->status))
                    <tr>
                        <td><strong>{{ $row->reference }}</strong><small>{{ $row->created_at?->format('M j, Y') }}</small></td>
                        <td>{{ trim($row->user?->first_name.' '.$row->user?->last_name) ?: 'Guest' }}<small>{{ $row->booking?->service_name }}</small></td>
                        <td data-label="Amount">{{ $money($pending ? $row->booking?->total_price : $row->amount) }}</td>
                        <td data-label="Status" class="ad-state-{{ strtolower($status) }}">{{ $status }}</td>
                        <td><button type="button" class="ad-review" aria-label="{{ $pending ? 'Review objection' : 'View request' }}" data-dispute-open="dispute-{{ $row->id }}">{{ $pending ? 'Review' : 'View' }} ›</button></td>
                    </tr>
                @empty
                    <tr><td colspan="5">No requests in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('jordan.live.pager')
    </section>
    @foreach($records as $row)
        @php($booking = $row->booking)
        @php($status = $statusLabels[$row->status] ?? Str::headline($row->status))
        <dialog class="ad-dispute-dialog" id="dispute-{{ $row->id }}" aria-labelledby="dispute-heading-{{ $row->id }}">
            <div class="ad-dispute-head">
                <h2 id="dispute-heading-{{ $row->id }}">Refund request <small>{{ $row->reference }}</small></h2>
                <span class="ad-state-{{ strtolower($status) }}">{{ $status }}</span>
                <button type="button" data-dispute-close aria-label="Close">×</button>
            </div>
            <div class="ad-dispute-body" tabindex="0" aria-label="Request details">
                <div class="ad-dispute-grid">
                    <section class="ac-post">
                        <h3>Booking information</h3>
                        <dl>
                            <dt>Tourist</dt><dd>{{ trim($row->user?->first_name.' '.$row->user?->last_name) ?: 'Guest' }}</dd>
                            <dt>Provider</dt><dd>{{ $row->provider?->business_name ?? '—' }}</dd>
                            <dt>Booking reference</dt><dd>@if($booking)<a href="{{ route('checkout',$booking) }}">{{ $booking->booking_number }} ↗</a>@else—@endif</dd>
                        </dl>
                    </section>
                    <section class="ac-post">
                        <h3>Financial information</h3>
                        <dl>
                            <dt>Booking amount</dt><dd>{{ $money($booking?->total_price) }}</dd>
                            <dt>Settlement status</dt><dd>{{ $booking?->settlement_status ? Str::headline($booking->settlement_status) : '—' }}</dd>
                            <dt>Commission rate</dt><dd>{{ $booking ? number_format($booking->commission_rate,3). '%' : '—' }}</dd>
                        </dl>
                    </section>
                </div>
                <section class="ac-post">
                    <h3>Tourist objection</h3>
                    <small>Submitted on {{ $row->created_at?->format('M j, Y') }}</small>
                    <p>{{ $row->reason }}</p>
                    @if($row->evidence_path)<a href="{{ route('admin.evidence',$row) }}">Download evidence</a>@endif
                </section>
                <section class="ac-post">
                    <h3>Decision</h3>
                    @if($row->status==='submitted' && $booking)
                        <form class="ad-decision" data-total="{{ $booking->total_price }}" method="post" action="{{ route('admin.save',['objections',$row->id]) }}">
                            @csrf
                            <label>Refund percentage<input type="number" name="refund_rate" min="0" max="100" step=".001"></label>
                            <label>Decision reason<textarea name="admin_response" required maxlength="1500" rows="3"></textarea></label>
                            <div class="ab-group">
                                <button class="btn" type="submit" name="status" value="approved">Approve refund</button>
                                <button class="btn secondary" type="submit" name="status" value="rejected">Reject request</button>
                            </div>
                        </form>
                    @else
                        <p>{{ $row->admin_response ?: 'No decision recorded.' }}</p>
                        @if($row->amount !== null)<p>{{ $money($row->amount) }}</p>@endif
                    @endif
                </section>
            </div>
        </dialog>
    @endforeach
</section>
