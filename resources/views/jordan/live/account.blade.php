@extends('jordan.live.workspace', ['heading' => 'Traveler account', 'workspace' => 'account', 'tabs' => [
    'overview'=>'Overview','trips'=>'Saved trips','bookings'=>'Bookings','favorites'=>'Favorites','payments'=>'Payments','invoices'=>'Invoices',
    'refunds'=>'Refunds','objections'=>'Financial objections','posts'=>'Community posts','notifications'=>'Notifications','settings'=>'Settings',
]])
@section('workspace')
@if($tab === 'overview')
    <h2>Welcome, {{ $user->first_name }}</h2>
    <div class="actions"><a class="btn" href="{{ route('planner') }}">Plan a trip</a><a class="btn secondary" href="{{ route('provider.apply') }}">Become a provider</a></div>
@endif
@if($tab === 'bookings')
<div class="tabs">@foreach([''=>'All','upcoming'=>'Upcoming','previous'=>'Previous','cancelled'=>'Cancelled'] as $key=>$label)
    <a class="tab" href="{{ route('account',['tab'=>'bookings','state'=>$key]) }}" @if(request('state','')===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</div>
@endif
@if($tab === 'settings')
    @include('jordan.live.settings')
@elseif($tab === 'notifications')
    @include('jordan.live.notifications')
@else
    @forelse($records as $row)
        <article class="panel">
            @switch($tab)
                @case('overview') @case('bookings')
                    <a class="text-link" href="{{ route('checkout',$row) }}">{{ $row->service_name }}</a> · {{ $row->start_at?->format('d M Y H:i') }} · JOD {{ $row->total_price }}
                    · {{ $row->status==='confirmed' && $row->end_at?->isPast() ? 'Completed' : str($row->status)->headline() }} @break
                @case('trips')
                    <a class="text-link" href="{{ route('planner',$row) }}">{{ $row->title }}</a> · {{ $row->start_date->format('d M Y') }} · {{ str($row->status)->headline() }} @break
                @case('favorites')
                    @if($row->destination)<a class="text-link" href="{{ route('destinations',$row->destination_id) }}">{{ $row->destination->name }}</a>
                    @elseif($row->service)<a class="text-link" href="{{ route('marketplace',$row->service_id) }}">{{ $row->service->name }}</a>@endif @break
                @case('invoices')
                    <a class="text-link" href="{{ route('checkout',['booking'=>$row,'view'=>'invoice']) }}">{{ $row->invoice_number }}</a> · JOD {{ $row->total_price }} @break
                @case('posts')
                    <p>{{ $row->content }}</p><span class="badge">{{ str($row->status)->headline() }}</span>
                    @if($row->status==='published') <a class="text-link" href="{{ route('community',$row) }}">View conversation</a> @endif @break
                @default
                    <a class="text-link" href="{{ route('checkout',$row->booking) }}">{{ $row->reference }}</a> · {{ str($row->transaction_type)->headline() }}
                    · {{ str($row->status)->headline() }} @if($row->amount !== null) · JOD {{ $row->amount }} @endif
                    @if($row->reason)<p>{{ $row->reason }}</p>@endif @if($row->admin_response)<p>{{ $row->admin_response }}</p>@endif
            @endswitch
        </article>
    @empty <p class="empty">There are no records to show.</p> @endforelse
    @include('jordan.live.pager')
@endif
@endsection
