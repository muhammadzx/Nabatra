@extends('jordan.live.page', ['title' => $booking->booking_number])
@section('platform')
@php($order = $booking->record_type === 'order')
@php($invoice = $order && request('view') === 'invoice')
@php($owner = auth()->id() === $booking->user_id)
@php($touristOwner = $owner && auth()->user()->role === 'tourist')
@include('jordan.live.banner', [
    'heading' => $invoice ? $booking->invoice_number : ($booking->service_name ?? $booking->booking_number),
    'eyebrow' => $invoice ? 'Invoice' : ($order ? 'Booking order' : 'Booking'), 'scene' => 'services',
    'summary' => str($completed ? 'completed' : $booking->status)->headline().' · JOD '.$booking->total_price
        .($booking->start_at ? ' · '.$booking->start_at->format('d M Y · H:i') : ''),
])
<div class="stack">
    <section class="panel stack">
        @if($order)
            <div class="actions"><a class="btn secondary" href="{{ route('checkout', $booking) }}{{ $invoice ? '' : '?view=invoice' }}">{{ $invoice ? 'View order' : 'View invoice' }}</a>
            @if($invoice)<button type="button" class="btn secondary" data-print>Print invoice</button>@endif</div>
            @foreach($booking->children as $child)<p><a class="text-link" href="{{ route('checkout',$child) }}">{{ $child->service_name }}</a> · {{ str($child->status)->headline() }} · JOD {{ $child->total_price }}</p>@endforeach
        @else
            <p>{{ $booking->resource_name }} · {{ $booking->participants_count }} travelers</p>
            @if(!$providerAccess && $booking->parent_id)<a class="text-link" href="{{ route('checkout',$booking->parent_id) }}">View order and invoice</a>@endif
            @if($providerAccess)<p>Settlement · {{ str($booking->settlement_status)->headline() }} · {{ $booking->settlement_due_at?->format('d M Y') }}</p>@endif
            @if($booking->cancellation_reason)<p>Cancellation reason · {{ $booking->cancellation_reason }}</p>@endif
        @endif
        <h2>Transaction history</h2>
        @foreach($booking->transactions as $entry)
          @if(($owner || $order) ? in_array($entry->transaction_type,['payment','refund','platform_advance','objection']) || ($entry->transaction_type === 'refund_adjustment' && $entry->reason) : (!$providerAccess || in_array($entry->transaction_type,['provider_earning','platform_commission','refund_adjustment','cancellation_penalty','compensation','penalty_recovery'])))
            <div><strong>{{ str($entry->transaction_type)->headline() }}</strong> · {{ str($entry->status)->headline() }} @if($entry->amount !== null) · JOD {{ $entry->amount }} @endif
                @if($entry->reason)<br>{{ $entry->reason }}@endif @if($entry->admin_response)<br>{{ $entry->admin_response }}@endif</div>
          @endif
        @endforeach
    </section>
    @if(!$order && ($touristOwner || $providerAccess) && $booking->status === 'confirmed' && $booking->start_at?->isFuture())
        <section class="panel"><details><summary>{{ $providerAccess ? 'Cancel as provider' : 'Cancel booking' }}</summary>
            <form class="stack" method="POST" action="{{ route('checkout.cancel',$booking) }}">@csrf
                <p>{{ $providerAccess ? 'The traveler receives a full refund and separate 15% compensation.' : (($booking->start_at->getTimestamp() - now()->getTimestamp()) < 172800 ? 'A 15% penalty applies.' : 'A full refund applies.') }}</p>
                <label>Reason<textarea name="reason" required maxlength="1000"></textarea></label><div><button class="btn danger">Confirm cancellation</button></div>
            </form>
        </details></section>
        @if($touristOwner)<section class="panel"><details><summary>Reschedule</summary>
            <form class="stack" method="POST" action="{{ route('checkout.reschedule',$booking) }}">@csrf
                <p>No cancellation penalty. The new availability and any price difference are calculated by the server.</p>
                <label>New date and time<input type="datetime-local" name="start_at" value="{{ $booking->start_at->format('Y-m-d\TH:i') }}" required></label>
                @if($booking->service->pricing_type === 'night')<label>Nights<input type="number" name="quantity" min="1" max="30" value="{{ $booking->quantity }}" required></label>@endif
                @if($resources->isNotEmpty())<label>Resource<select name="resource_id"><option value="">Choose a resource</option>
                    @foreach($resources as $resource)<option value="{{ $resource->id }}" @selected($booking->resource_id === $resource->id)>{{ $resource->name }} · JOD {{ $resource->price }}</option>@endforeach
                </select></label>@endif
                <label>Additional payment scenario<select name="scenario"><option value="approved">Approved test payment</option><option value="declined">Declined test payment</option></select></label>
                <div><button class="btn">Confirm rescheduling</button></div>
            </form>
        </details></section>@endif
    @endif
    @if($touristOwner && $completed && !$order)
        @unless($booking->review)<section class="panel"><details><summary>Write a review</summary>
            <form method="POST" class="stack" action="{{ route('checkout.review',$booking) }}">@csrf
                <label>Rating<select name="rating">@foreach([5,4,3,2,1] as $rating)<option>{{ $rating }}</option>@endforeach</select></label>
                <label>Review<textarea name="comment" required maxlength="1500"></textarea></label><div><button class="btn">Publish review</button></div>
            </form>
        </details></section>@endunless
        @if($booking->objection_deadline?->isFuture() && !$booking->transactions->contains('transaction_type','objection'))
            <section class="panel"><details><summary>Submit financial objection</summary>
                <form method="POST" class="stack" action="{{ route('checkout.object',$booking) }}" enctype="multipart/form-data">@csrf
                    <label>Reason<textarea name="reason" required maxlength="1500"></textarea></label>
                    <label>Supporting evidence<input name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png"></label><div><button class="btn">Submit objection</button></div>
                </form>
            </details></section>
        @endif
    @endif
    @if($touristOwner && $alternatives->isNotEmpty())<section class="panel"><h2>Alternative services</h2>
        @foreach($alternatives as $alternative)<p><a class="text-link" href="{{ route('marketplace', ['detail' => $alternative->id,'replacement' => $booking->id]) }}">{{ $alternative->name }}</a></p>@endforeach
    </section>@endif
</div>
@endsection
