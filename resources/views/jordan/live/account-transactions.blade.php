@php
    $objections = $tab === 'objections';
    $tableLabel = $objections ? 'Financial objections' : 'Transaction history';
@endphp
@if($records->isEmpty())
    <p class="empty">{{ $objections ? 'There are no financial objections to show.' : 'There are no transactions to show.' }}</p>
@else
    <div class="table-scroll" role="region" aria-label="{{ $tableLabel }}" tabindex="0">
        <table class="data-table account-transactions account-mobile-table">
            <caption class="sr-only">{{ $tableLabel }}</caption>
            <thead>
                <tr>
                    <th scope="col">Type</th>
                    <th scope="col">Date</th>
                    <th scope="col">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col">Reference</th>
                    @if($objections)
                        <th scope="col">Objection reason</th>
                        <th scope="col">Admin response</th>
                    @endif
                    <th scope="col">{{ $objections ? 'Booking' : 'Invoice' }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($records as $row)
                    @php
                        $order = $objections ? null : ($row->booking?->record_type === 'order' ? $row->booking : $row->booking?->parent);
                        $date = $row->processed_at ?? $row->created_at;
                        $statusClass = match ($row->status) {
                            'failed', 'rejected' => 'record-summary__status--failed',
                            'succeeded', 'approved' => '',
                            default => 'record-summary__status--neutral',
                        };
                    @endphp
                    <tr>
                        <th scope="row">{{ str($row->transaction_type)->headline() }}</th>
                        <td data-label="Date">@if($date)<time datetime="{{ $date->toDateString() }}">{{ $date->format('d M Y') }}</time>@else — @endif</td>
                        <td data-label="Amount">{{ $row->amount !== null ? 'JOD '.$row->amount : '—' }}</td>
                        <td data-label="Status"><span class="record-summary__status {{ $statusClass }}">{{ str($row->status)->headline() }}</span></td>
                        <td data-label="Reference" class="account-transactions__reference account-mobile-table__wide">{{ $row->reference }}</td>
                        @if($objections)
                            <td data-label="Objection reason" class="account-transactions__reference account-mobile-table__wide">{{ $row->reason ?: '—' }}</td>
                            <td data-label="Admin response" class="account-transactions__reference account-mobile-table__wide">{{ $row->admin_response ?: '—' }}</td>
                        @endif
                        <td class="account-mobile-table__action" data-label="{{ $objections ? 'Booking' : 'Invoice' }}">
                            @if($objections && $row->booking)
                                <a class="btn secondary" href="{{ route('checkout', $row->booking) }}">View booking</a>
                            @elseif(!$objections && $order?->invoice_number)
                                <a class="btn secondary" href="{{ route('checkout', ['booking' => $order, 'view' => 'invoice']) }}">View invoice</a>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@include('jordan.live.pager')
