@if($tab==='overview')
    @include('jordan.live.admin-overview')
@elseif($tab==='destinations')
    @include('jordan.live.admin-destinations')
@elseif($tab==='bookings')
    @include('jordan.live.admin-bookings')
@elseif($tab==='services')
    @include('jordan.live.admin-services')
@elseif($tab==='reviews')
    @include('jordan.live.admin-reviews')
@elseif($tab==='posts')
    @include('jordan.live.admin-community')
@elseif($tab==='notifications')
    @include('jordan.live.notifications')
@elseif($tab!=='overview')
    <form class="panel filters-row" method="GET" action="{{ route('admin',$tab) }}">
        @foreach(request()->only('from','to') as $field=>$value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <label>Search<input type="search" name="q" value="{{ request('q') }}"></label>
        <label>Status<input type="text" name="status" value="{{ request('status') }}"></label>
        <label>Sort<select name="sort"><option value="newest">Newest first</option><option value="oldest" @selected(request('sort')==='oldest')>Oldest first</option></select></label>
        <button class="btn">Apply filters</button>
    </form>
    @if(in_array($tab,['categories','destinations'],true))
        <section class="panel"><details><summary>{{ $tab==='categories'?'Add category':'Add destination' }}</summary>
            @include('jordan.live.admin-form',['row'=>null])
        </details></section>
    @endif
    @forelse($records as $row)
        <article class="panel stack">
            @switch($tab)
                @case('users')
                    @include('jordan.live.record-summary', ['title' => $row->first_name.' '.$row->last_name, 'status' => str($row->status)->headline(), 'facts' => ['Email' => $row->email, 'Role' => str($row->role)->headline()]])
                    @if(auth()->id()!==$row->id)
                        <form class="actions" method="POST" action="{{ route('admin.save',['users',$row->id]) }}">@csrf<label>Account status<select name="status">
                            @foreach(['active','suspended','inactive'] as $status)<option value="{{ $status }}" @selected($row->status===$status)>{{ ucfirst($status) }}</option>@endforeach
                        </select></label><button class="btn secondary">Save status</button></form>
                    @endif @break
                @case('applications') @case('providers')
                    @include('jordan.live.record-summary', ['title' => $row->business_name, 'status' => str($row->verification_status)->headline(), 'facts' => ['Email' => $row->user->email, 'Governorate' => $row->governorate, 'License' => $row->license_number]])
                    <a class="text-link" href="{{ route('provider.license',$row) }}">Download license</a>
                    @if($row->verification_status==='pending')
                        <details><summary>Review application</summary><form class="stack" method="POST" action="{{ route('admin.save',['applications',$row->id]) }}">@csrf
                            <label>Decision<select name="verification_status"><option value="approved">Approve</option><option value="rejected">Reject</option></select></label>
                            <label>Rejection reason<textarea name="rejection_reason" maxlength="1500"></textarea></label><div><button class="btn">Record decision</button></div>
                        </form></details>
                    @endif @break
                @case('categories') @case('destinations')
                    <details><summary class="record-summary__toggle"><span>{{ $row->name }}</span><span class="record-summary__status">{{ $row->is_active ? 'Active' : 'Inactive' }}</span></summary>
                        @include('jordan.live.admin-form',['row'=>$row])
                    </details>@break
                @case('services')
                    @include('jordan.live.record-summary', ['title' => $row->name, 'status' => str($row->status)->headline(), 'facts' => ['Provider' => $row->provider->business_name, 'Price' => 'JOD '.$row->price]])
                    <form class="actions" method="POST" action="{{ route('admin.save',['services',$row->id]) }}">@csrf
                        <label>Listing status<select name="status"><option value="active">Active</option><option value="inactive" @selected($row->status==='inactive')>Inactive</option></select></label>
                        <button class="btn secondary">Save status</button>
                    </form>@break
                @case('orders') @case('invoices') @case('bookings') @case('settlements')
                    @include('jordan.live.booking-record', ['bookingRecord' => $row, 'recordTitle' => $tab === 'invoices' ? $row->invoice_number : null, 'recordStatus' => str($tab === 'settlements' ? $row->settlement_status : $row->status)->headline(), 'recordDate' => $tab === 'settlements' ? $row->settlement_due_at : null, 'recordDateLabel' => $tab === 'settlements' ? 'Settlement due' : null, 'recordUrl' => route('checkout', ['booking' => $row, 'view' => $tab === 'invoices' ? 'invoice' : null])]) @break
                @case('posts') @case('comments') @case('reviews')
                    @include('jordan.live.record-summary', ['title' => $tab === 'reviews' ? $row->booking->service_name : $row->user->first_name, 'status' => str($row->status)->headline()])
                    <p class="post-text">{{ $tab==='reviews'?$row->comment:$row->content }}</p>
                    <form class="actions" method="POST" action="{{ route('admin.save',[$tab,$row->id]) }}">@csrf
                        <label>Visibility<select name="status"><option value="published">Published</option><option value="hidden" @selected($row->status==='hidden')>Hidden</option></select></label>
                        <button class="btn secondary">Record moderation</button>
                    </form>@break
                @case('objections')
                    @include('jordan.live.record-summary', ['title' => $row->booking->service_name, 'status' => str($row->status)->headline(), 'facts' => ['Traveler' => $row->user?->email, 'Provider' => $row->provider?->business_name, 'Original total' => 'JOD '.$row->booking->total_price, 'Commission' => $row->booking->commission_rate.'%']])
                    <p>{{ $row->reason }}</p>@if($row->evidence_path)<a class="text-link" href="{{ route('admin.evidence',$row) }}">Download evidence</a>@endif
                    @if($row->status==='submitted')
                        <details><summary>Review objection</summary>
                        <form method="POST" class="stack" action="{{ route('admin.save',['objections',$row->id]) }}" data-refund-form data-total="{{ $row->booking->total_price }}" data-commission="{{ $row->booking->commission_rate }}">@csrf
                            <label>Decision<select name="status"><option value="approved">Approve refund</option><option value="rejected">Reject objection</option></select></label>
                            <label>Refund percentage<input type="number" name="refund_rate" min="0" max="100" step=".001" value="40"></label>
                            <p class="notice" role="status" data-refund-preview></p>
                            <label>Decision note<textarea name="admin_response" required maxlength="1500"></textarea></label><div><button class="btn">Record decision</button></div>
                        </form></details>
                    @else <p>{{ $row->admin_response }} · JOD {{ $row->amount }}</p>@endif @break
                @default
                    @include('jordan.live.record-summary', ['title' => str($row->transaction_type)->headline(), 'status' => str($row->status)->headline(), 'facts' => ['Reference' => $row->reference, 'Amount' => $row->amount !== null ? 'JOD '.$row->amount : null], 'url' => route('checkout', $row->booking), 'action' => 'Open booking record'])
            @endswitch
        </article>
    @empty<p class="empty">There are no records to show.</p>@endforelse
    @include('jordan.live.pager')
@endif
