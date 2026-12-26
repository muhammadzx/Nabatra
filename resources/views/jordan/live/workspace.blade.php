@extends('jordan.live.page', ['title' => $heading])
@section('platform')
@php
$accountOverview = $workspace === 'account' && $tab === 'overview';
$providerWorkspace = $workspace === 'provider';
$providerOverview = $workspace === 'provider' && $tab === 'overview';
$providerProfilePage = $workspace === 'provider' && $tab === 'profile';
$providerServicesPage = $workspace === 'provider' && in_array($tab, ['services', 'resources', 'availability', 'calendar', 'bookings', 'reviews', 'wallet', 'notifications'], true);
$providerNavIcons = [
    'overview'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    'services'=>'<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M10 12v2h4v-2"/>',
    'resources'=>'<path d="M4 7h16v14H4zM8 7V4h8v3M8 12h8M8 16h5"/>',
    'bookings'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 14h2m4 0h2m-8 4h2"/>',
    'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m4 5 2 2 4-4"/>',
    'availability'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m4 5 2 2 4-4"/>',
    'coverage'=>'<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
    'wallet'=>'<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18m-5 5h2"/>',
    'reviews'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/>',
    'notifications'=>'<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/>',
    'settings'=>'<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.6.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.6-.9l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-1.9l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.6-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.6.9l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1-.1 1.8Z"/>',
    'trips'=>'<path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15m6-12v15"/>',
    'favorites'=>'<path d="M12 21 4 13C-2 6 7 1 12 7c5-6 14-1 8 6Z"/>',
    'transactions'=>'<path d="M3 7h18m-4-4 4 4-4 4M21 17H3m4-4-4 4 4 4"/>',
    'objections'=>'<path d="M12 3 2 21h20ZM12 9v5m0 3v1"/>',
    'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
];
@endphp
<div class="dashboard{{ $workspace === 'admin' ? ' admin-dashboard' : '' }}{{ $workspace === 'account' ? ' account-dashboard' : '' }}{{ $accountOverview ? ' account-overview' : '' }}{{ $providerWorkspace ? ' provider-dashboard' : '' }}{{ $providerOverview ? ' provider-dashboard--overview' : '' }}">
    @if($workspace === 'admin')
        @include('jordan.live.admin-sidebar')
    @else
    <aside class="panel workspace-sidebar" id="workspace-navigation">
        @if($workspace === 'provider')
            <div class="provider-sidebar__identity">
                <div><strong>{{ $profile->business_name }}</strong><span>{{ $profile->verification_status === 'approved' ? 'Verified partner' : str($profile->verification_status)->headline() }}</span></div>
                <span class="provider-sidebar__mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 21V5l8-2 8 2v16M8 8h2m4 0h2M8 12h2m4 0h2m-7 9v-5h6v5"/></svg></span>
            </div>
        @else
            <strong class="workspace-sidebar__title">{{ $workspace === 'account' ? trim($user->first_name.' '.$user->last_name) : $heading }}</strong>
        @endif
        <nav aria-label="{{ $heading }} navigation">
            @foreach($tabs as $key => $label)
                @continue($workspace === 'account' && $key === 'settings')
                <a class="side-link{{ $workspace === 'provider' ? ' provider-sidebar__link' : '' }}" href="{{ route($workspace, $key) }}" title="{{ $label }}" @if($key === $tab) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" aria-hidden="true">{!! $providerNavIcons[$key] ?? $providerNavIcons['profile'] !!}</svg>
                    <span>{{ $workspace === 'provider' && $key === 'services' ? 'My Services' : $label }}</span>
                </a>
            @endforeach
        </nav>
    </aside>
    @endif
    <div class="dash-main stack">
        <button type="button" class="workspace-menu" aria-controls="workspace-drawer" aria-expanded="false">☰ Dashboard menu</button>
        @unless($workspace === 'admin' || $accountOverview || $providerOverview || $providerProfilePage || $providerServicesPage)
        @include('jordan.live.banner', [
            'heading' => $tabs[$tab] ?? 'Account settings',
            'eyebrow' => $heading,
            'scene' => 'workspace',
            'bannerAction' => $workspace === 'account' && $tab === 'notifications' && $records->isNotEmpty()
                ? ['url' => route('account.read'), 'label' => 'Mark all read']
                : null,
        ])
        @isset($counts)<div class="grid">
            @foreach($counts as $label => $value)<article class="panel"><span class="muted">{{ $label }}</span><strong class="metric" @if($workspace==='admin') data-admin-metric="{{ $label }}" @endif>{{ $value }}</strong></article>@endforeach
        </div>@endisset
        @endunless
        @yield('workspace')
    </div>
</div>
<dialog class="workspace-drawer" id="workspace-drawer" aria-label="{{ $heading }} navigation">
    <button type="button" class="workspace-drawer-close" aria-label="Close dashboard menu" autofocus>×</button>
</dialog>
@endsection
