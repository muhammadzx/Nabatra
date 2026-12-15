@extends('jordan.live.page', ['title' => $heading])
@section('platform')
@php($accountOverview = $workspace === 'account' && $tab === 'overview')
<div class="dashboard{{ $workspace === 'account' ? ' account-dashboard' : '' }}{{ $accountOverview ? ' account-overview' : '' }}">
    <aside class="panel workspace-sidebar">
        <strong class="workspace-sidebar__title">{{ $workspace === 'account' ? trim($user->first_name.' '.$user->last_name) : $heading }}</strong>
        <nav aria-label="{{ $heading }} navigation">
            @foreach($tabs as $key => $label)
                @continue($workspace === 'account' && $key === 'settings')
                <a class="side-link" href="{{ route($workspace, $key) }}" @if($key === $tab) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </aside>
    <div class="dash-main stack">
        @unless($accountOverview)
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
@endsection
