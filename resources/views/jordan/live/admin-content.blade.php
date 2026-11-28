@if($tab==='overview')
    <section class="panel"><h2>Marketplace activity</h2>
        <div class="chart-canvas" style="height:225px"><canvas aria-hidden="true" data-admin-chart="{{ json_encode($counts) }}"></canvas></div>
    </section>
@elseif($tab==='notifications')
    @include('jordan.live.notifications')
@elseif($tab!=='overview')
    <form class="panel filters-row" method="GET" action="{{ route('admin',$tab) }}">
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
                    <strong>{{ $row->first_name }} {{ $row->last_name }}</strong><p>{{ $row->email }} · {{ str($row->role)->headline() }} · {{ str($row->status)->headline() }}</p>
                    @if(auth()->id()!==$row->id)
                        <form class="actions" method="POST" action="{{ route('admin.save',['users',$row->id]) }}">@csrf<label>Account status<select name="status">
                            @foreach(['active','suspended','inactive'] as $status)<option value="{{ $status }}" @selected($row->status===$status)>{{ ucfirst($status) }}</option>@endforeach
                        </select></label><button class="btn secondary">Save status</button></form>
                    @endif @break
                @case('applications') @case('providers')
                    <strong>{{ $row->business_name }} · {{ str($row->verification_status)->headline() }}</strong>
                    <p>{{ $row->user->email }} · {{ $row->governorate }} · {{ $row->license_number }}</p>
                    <a class="text-link" href="{{ route('provider.license',$row) }}">Download license</a>
                    @if($row->verification_status==='pending')
                        <details><summary>Review application</summary><form class="stack" method="POST" action="{{ route('admin.save',['applications',$row->id]) }}">@csrf
                            <label>Decision<select name="verification_status"><option value="approved">Approve</option><option value="rejected">Reject</option></select></label>
                            <label>Rejection reason<textarea name="rejection_reason" maxlength="1500"></textarea></label><div><button class="btn">Record decision</button></div>
                        </form></details>
                    @endif @break
                @case('categories') @case('destinations')
                    <details><summary>{{ $row->name }} · {{ $row->is_active?'Active':'Inactive' }}</summary>
                        @include('jordan.live.admin-form',['row'=>$row])
                    </details>@break
                @case('services')
                    <strong>{{ $row->name }}</strong><p>{{ $row->provider->business_name }} · JOD {{ $row->price }}</p>
                    <form class="actions" method="POST" action="{{ route('admin.save',['services',$row->id]) }}">@csrf
                        <label>Listing status<select name="status"><option value="active">Active</option><option value="inactive" @selected($row->status==='inactive')>Inactive</option></select></label>
                        <button class="btn secondary">Save status</button>
                    </form>@break
                @case('orders') @case('invoices') @case('bookings') @case('settlements')
                    <a class="text-link" href="{{ route('checkout',['booking'=>$row,'view'=>$tab==='invoices'?'invoice':null]) }}">{{ $tab==='invoices'?$row->invoice_number:($row->service_name??$row->booking_number) }}</a>
                    <p>JOD {{ $row->total_price }} · {{ str($tab==='settlements'?$row->settlement_status:$row->status)->headline() }} @if($tab==='settlements') · {{ $row->settlement_due_at?->format('d M Y') }}@endif</p>@break
                @case('posts') @case('comments') @case('reviews')
                    <strong>{{ $tab==='reviews'?$row->booking->service_name:$row->user->first_name }} · {{ str($row->status)->headline() }}</strong>
                    <p class="post-text">{{ $tab==='reviews'?$row->comment:$row->content }}</p>
                    <form class="actions" method="POST" action="{{ route('admin.save',[$tab,$row->id]) }}">@csrf
                        <label>Visibility<select name="status"><option value="published">Published</option><option value="hidden" @selected($row->status==='hidden')>Hidden</option></select></label>
                        <button class="btn secondary">Record moderation</button>
                    </form>@break
                @case('objections')
                    <strong>{{ $row->booking->service_name }} · {{ str($row->status)->headline() }}</strong>
                    <p>Tourist · {{ $row->user?->email }} | Provider · {{ $row->provider?->business_name }}</p>
                    <p>Original · JOD {{ $row->booking->total_price }} · Commission {{ $row->booking->commission_rate }}%</p>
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
                    <strong>{{ $row->reference }} · {{ str($row->transaction_type)->headline() }}</strong>
                    <p>JOD {{ $row->amount }} · {{ str($row->status)->headline() }}</p>
                    <a class="text-link" href="{{ route('checkout',$row->booking) }}">Open booking record</a>
            @endswitch
        </article>
    @empty<p class="empty">There are no records to show.</p>@endforelse
    @include('jordan.live.pager')
@endif
