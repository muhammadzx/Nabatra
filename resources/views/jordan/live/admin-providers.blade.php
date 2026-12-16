@php
    $palette = ['#dba97b','#91af8b','#758fa0','#bb8e80'];
    $segments = [];
    $offset = 0;
    foreach ($distribution->values() as $index=>$count) {
        $end = $offset + 100*$count/max(1,$stats['Active']);
        if ($count) $segments[] = $palette[$index]." $offset% $end%";
        $offset = $end;
    }
    $dates = request()->only('from','to');
@endphp
<div class="ap" dir="ltr">
    <div class="ap-stats">
        @foreach($stats as $label=>$value)
            <div class="ap-card"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></div>
        @endforeach
    </div>
    <section class="ap-card">
        <h2>Provider distribution</h2>
        <div class="ap-chart">
            <div class="ap-ring" style="background:{{ $segments ? 'conic-gradient('.implode(',',$segments).')' : '#46524a' }}">
                <div><strong>{{ number_format($stats['Active']) }}</strong>Active</div>
            </div>
            <div class="ap-key">
                @foreach($types as $key=>$label)
                    <div><i style="background:{{ $palette[$loop->index] }}"></i>{{ $label }}
                        <b title="{{ $distribution[$key] }} active">{{ round(100*$distribution[$key]/max(1,$stats['Active']),1) }}%</b>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    <section class="ap-card">
        <div class="ap-tabs">
            @foreach(['all'=>'All providers','pending'=>'Applications','expiring'=>'Expiring licenses'] as $key=>$label)
                <a href="{{ route('admin',['tab'=>'providers','list'=>$key]+$dates+$filters) }}" @if($list===$key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form class="ap-search" method="get" action="{{ route('admin','providers') }}">
            @foreach($dates+['list'=>$list] as $key=>$value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label><input type="search" name="q" aria-label="Search providers" placeholder="Search providers" value="{{ $filters['q'] ?? '' }}" maxlength="100"><button aria-label="Search"><svg viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button></label>
            <select name="type" aria-label="Provider type">
                <option value="">All types</option>
                @foreach($types as $key=>$label)
                    <option value="{{ $key }}" @selected(($filters['type']??'')===$key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
        <div class="ap-row ap-head"><span>Provider</span><span>Type</span><span>License expiry</span><span>Status</span></div>
        @forelse($records as $row)
            @php
                $pending = $row->verification_status==='pending';
                $state = $row->verification_status==='approved' ? ($row->user?->role==='provider' ? $row->user->status : 'inactive') : $row->verification_status;
                $kind = ['guide'=>'Tour guide','restaurant'=>'Restaurant'][$row->kind] ?? $types[$row->kind];
                $expiry = $row->license_expiry_date;
                $tone = $state==='active' ? 'good' : ($pending ? 'wait' : 'bad');
            @endphp
            <div class="ap-row">
                <div><strong>{{ $row->business_name }}</strong><small>{{ $row->governorate }}</small></div>
                <span>{{ $kind }}</span>
                <span @class(['bad'=>$expiry?->lte(today()->addDays(30))])><span class="ap-mobile">Expiry · </span>{{ $expiry?->format('M j, Y') ?? '—' }}</span>
                <span class="{{ $tone }}">{{ ucfirst($state) }}</span>
                <button type="button" data-open="provider-{{ $row->id }}">{{ $pending ? 'Review' : 'View' }} ›</button>
            </div>
            <dialog id="provider-{{ $row->id }}" aria-labelledby="ap-title-{{ $row->id }}">
                <div class="ap-line"><h2 id="ap-title-{{ $row->id }}">{{ $pending ? 'Provider application' : 'Provider details' }}</h2>
                    <span class="{{ $tone }}">● {{ $pending ? 'Pending review' : ucfirst($state) }}</span>
                    <button type="button" data-close aria-label="Close">×</button>
                </div>
                <section class="ap-card">
                    <h2>{{ $row->business_name }}</h2>
                    <span>{{ $kind }} · {{ $row->governorate }}, Jordan</span>
                    <dl>
                        @foreach(['Applicant'=>trim($row->user?->first_name.' '.$row->user?->last_name),'Email'=>$row->user?->email,'Submitted on'=>$row->created_at?->format('M j, Y'),'License expiry'=>$expiry?->format('M j, Y'),'License number'=>$row->license_number] as $label=>$value)
                            <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                        @endforeach
                    </dl>
                    @if($row->rejection_reason)<p class="bad">Rejection reason · {{ $row->rejection_reason }}</p>@endif
                </section>
                <section class="ap-card">
                    <h2>License document</h2>
                    <div class="ap-line">
                        @if($row->license_mime)
                            <span>License · {{ strtoupper(pathinfo($row->license_path, PATHINFO_EXTENSION)) }}</span>
                            <a href="{{ route('provider.license.preview',$row) }}" target="_blank" rel="noopener">Preview ↗</a>
                            <a href="{{ route('provider.license',$row) }}">Download</a>
                        @else
                            <span>Document unavailable</span>
                        @endif
                    </div>
                </section>
                @if($pending)
                    <form method="post" action="{{ route('admin.save',['applications',$row]) }}">
                        @csrf
                        <label hidden>Rejection reason<textarea name="rejection_reason" maxlength="1500" rows="3" disabled></textarea></label>
                        <div class="ap-line">
                            <button type="button" data-reject>Reject application</button>
                            <button class="btn" name="verification_status" value="approved">Approve provider</button>
                        </div>
                    </form>
                @endif
            </dialog>
        @empty
            <p>No providers match these filters.</p>
        @endforelse
        @include('jordan.live.pager')
    </section>
</div>
