@php
    $sections = [
        'Workspace' => ['overview'=>'Overview'],
        'Management' => ['users'=>'Tourists','providers'=>'Providers','destinations'=>'Destinations','services'=>'Services','posts'=>'Community'],
        'Operations' => ['bookings'=>'Bookings','payments'=>'Financials','refunds'=>'Refunds & disputes','reviews'=>'Reviews','contact'=>'Contact messages'],
        'System' => ['notifications'=>'Notifications'],
    ];
    $icons = [
        'users'=>'<circle cx="9" cy="8" r="3.5"/><path d="M2 20v-2a7 5 0 0 1 14 0v2M16 5a3.5 3.5 0 0 1 0 7m2 2q4 1 4 6"/>',
        'providers'=>'<path d="M2 21h20M5 21V4h10v17m0-13h5v13M9 8h2m-2 4h2m-2 4h2"/>',
        'destinations'=>'<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'posts'=>'<path d="M4 17a9 9 0 1 1 4 3l-6 2Z"/>',
        'payments'=>$providerNavIcons['wallet'],
        'refunds'=>'<path d="M3 4v6h6M3 10a9 9 0 1 1 1 7"/>',
        'contact'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m3 6 9 7 9-7"/>',
    ] + $providerNavIcons;
    $badges = [
        'providers'=>[$counts['Pending applications'] ?? \App\Models\ProviderProfile::where('verification_status','pending')->when(request('from'), fn ($q) => $q->where('created_at','>=',request()->date('from'))->where('created_at','<',request()->date('to')->addMinute()))->count(), 'Pending applications', 'applications', 'pending'],
        'refunds'=>[$counts['Open objections'] ?? \App\Models\Transaction::where('transaction_type','objection')->where('status','submitted')->when(request('from'), fn ($q) => $q->where('created_at','>=',request()->date('from'))->where('created_at','<',request()->date('to')->addMinute()))->count(), 'Open objections', 'objections', 'submitted'],
    ];
    $activeSection = match ($tab) {
        'applications'=>'providers', 'categories'=>'services', 'comments'=>'posts', 'orders'=>'bookings',
        'invoices','earnings','settlements'=>'payments', 'objections','compensation','penalties'=>'refunds',
        default=>$tab,
    };
@endphp
<aside id="workspace-navigation" class="admin-rail" dir="ltr">
    <div class="admin-rail__brand">
        <img class="admin-rail__brand-full" src="{{ asset('images/branding/nabatra-logo.svg') }}" alt="Nabatra">
        <img class="admin-rail__brand-icon" src="{{ asset('images/branding/nabatra-icon.svg') }}" alt="" aria-hidden="true">
        <div><span>Admin workspace</span></div>
    </div>
    <nav aria-label="Admin workspace navigation">
        @foreach($sections as $group=>$links)
            <div class="admin-rail__group" role="group" aria-label="{{ $group }}">
                <div class="admin-rail__label">{{ $group }}</div>
                @foreach($links as $key=>$label)
                    <div class="admin-rail__row" @if($activeSection === $key) data-current @endif>
                        <a href="{{ route('admin',['tab'=>$key] + request()->only('from','to')) }}"
                           @if($tab === $key) aria-current="page" @endif title="{{ $label }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$key] !!}</svg><span>{{ $label }}</span>
                        </a>
                        @if(!empty($badges[$key][0]))
                            @php([$number,$hint,$target,$status] = $badges[$key])
                            <a class="admin-rail__count" href="{{ route('admin',['tab'=>$target,'status'=>$status] + request()->only('from','to')) }}" title="{{ $hint }}" aria-label="{{ $hint }} ({{ $number }})">{{ $number }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </nav>
</aside>
