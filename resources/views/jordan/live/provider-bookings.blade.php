@push('head')
<link rel="stylesheet" href="{{ asset('jordan/provider-bookings.css') }}?v={{ filemtime(public_path('jordan/provider-bookings.css')) }}">
@endpush
<section class="provider-services-page partner-bookings">
    <div class="provider-services__heading"><h1>Bookings</h1></div>
    <div class="provider-services__metrics">
        @foreach(['total','pending','confirmed','completed'] as $metric)
            <article><span>{{ ucfirst($metric) }}</span><strong>{{ $metric === 'total' ? $counts->sum() : $counts->get($metric,0) }}</strong></article>
        @endforeach
    </div>
    <section class="provider-services__list">
        <form class="pb-search" method="get" action="{{ route('provider','bookings') }}">
            <input name="q" value="{{ $search }}" type="search" maxlength="120" placeholder="Search by booking ID or customer..." aria-label="Search by booking ID or customer">
            <button aria-label="Search" name="status" value="{{ $filter }}"><svg viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button>
            <div class="pb-filters">
                @foreach($filters as $choice)
                    <button name="status" value="{{ $choice }}" aria-pressed="{{ $filter === $choice ? 'true' : 'false' }}">{{ ucfirst($choice) }}</button>
                @endforeach
            </div>
        </form>
        <div class="pb-row pb-head" aria-hidden="true"><span>Booking</span><span>Date</span><span>Amount</span><span>Status</span></div>
        @forelse($records as $item)
            @php
                $customer = trim($item->user?->first_name.' '.$item->user?->last_name) ?: 'Traveler';
                $date = $item->start_at?->format('M j, Y') ?? 'Unscheduled';
                if ($item->start_at && $item->end_at && !$item->start_at->isSameDay($item->end_at)) {
                    $date = $item->start_at->format($item->start_at->isSameYear($item->end_at) ? 'M j' : 'M j, Y')
                        .' – '.$item->end_at->format($item->start_at->isSameMonth($item->end_at) ? 'j, Y' : 'M j, Y');
                }
                $activity = array_filter(['Booking created'=>$item->created_at,'Booking confirmed'=>$item->confirmed_at,
                    'Booking completed'=>$item->completed_at ?? ($item->display_status === 'completed' ? $item->end_at : null),
                    'Booking cancelled'=>$item->cancelled_at]);
            @endphp
            <button class="pb-row" type="button" aria-haspopup="dialog" aria-controls="booking-{{ $item->id }}">
                <span><small>{{ $item->booking_number }}</small><strong>{{ $customer }}</strong>{{ $item->service_name }}</span>
                <span>{{ $date }}</span>
                <span>JOD {{ $item->total_price }}</span>
                <span data-booking-state="{{ $item->display_status }}">{{ ucfirst($item->display_status) }}</span>
                <span aria-hidden="true">›</span>
            </button>
            <dialog id="booking-{{ $item->id }}" class="pb-drawer" aria-labelledby="pb-title-{{ $item->id }}">
                <div class="pb-title">
                    <div><h2 id="pb-title-{{ $item->id }}">Booking details</h2>{{ $item->booking_number }}</div>
                    <span data-booking-state="{{ $item->display_status }}">{{ ucfirst($item->display_status) }}</span>
                    <button type="button" aria-label="Close booking details" autofocus>×</button>
                </div>
                <dl>
                    <div><dt>Customer</dt><dd>{{ $customer }}</dd></div>
                    <div><dt>Service</dt><dd>{{ $item->service_name }}</dd></div>
                    <div><dt>Booking date</dt><dd>{{ $date }}<br>{{ $item->start_at?->format('H:i') }}@if($item->end_at) – {{ $item->end_at->format('H:i') }}@endif</dd></div>
                    <div><dt>Total amount</dt><dd>JOD {{ $item->total_price }}</dd></div>
                    @if($item->resource_name)<div><dt>Resource</dt><dd>{{ $item->resource_name }}</dd></div>@endif
                    <div><dt>Travelers</dt><dd>{{ $item->participants_count }}</dd></div>
                </dl>
                <h3>Booking activity</h3>
                <ol>
                    @foreach($activity as $event=>$at)
                        <li>{{ $event }}<small>{{ $at->format('M j, Y · H:i') }}</small></li>
                    @endforeach
                </ol>
                @if($item->cancellation_reason)<p>Cancellation reason · {{ $item->cancellation_reason }}</p>@endif
                <a class="btn secondary" href="{{ route('checkout',$item) }}">View full details</a>
                @if($item->status === 'confirmed' && $item->start_at?->isFuture())
                    <details @if(old('cancel_id') == $item->id) open @endif>
                        <summary>Cancel booking</summary>
                        <form class="stack" method="post" action="{{ route('checkout.cancel',$item) }}">
                            @csrf
                            <input type="hidden" name="cancel_id" value="{{ $item->id }}">
                            <p>The traveler receives a full refund and 15% compensation.</p>
                            <label>Reason<textarea required name="reason" maxlength="1000">{{ old('cancel_id') == $item->id ? old('reason') : '' }}</textarea></label>
                            @if(old('cancel_id') == $item->id)<span role="alert">{{ $errors->first() }}</span>@endif
                            <button class="btn danger">Confirm cancellation</button>
                        </form>
                    </details>
                @endif
            </dialog>
        @empty
            <p>No bookings found. <a class="text-link" href="{{ route('provider','bookings') }}">Show all bookings</a></p>
        @endforelse
        @include('jordan.live.pager')
    </section>
</section>
@push('scripts')
<script>
document.querySelectorAll('.partner-bookings button.pb-row').forEach(row => {
    const drawer = document.getElementById(row.getAttribute('aria-controls'));
    row.onclick = () => drawer.showModal();
    drawer.querySelector('.pb-title button').onclick = () => drawer.close();
    drawer.onclick = event => {
        if (event.target === drawer && event.clientX < drawer.getBoundingClientRect().left) drawer.close();
    };
    if (drawer.querySelector('details[open]')) drawer.showModal();
});
</script>
@endpush
