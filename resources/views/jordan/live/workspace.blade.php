@extends('jordan.live.page', ['title' => $heading])
@section('platform')
<div class="dashboard">
    <aside class="panel" aria-label="{{ $heading }} navigation">
        <strong>{{ $heading }}</strong>
        @foreach($tabs as $key => $label)<a class="side-link" href="{{ route($workspace, $key) }}" @if($key === $tab) aria-current="page" @endif>{{ $label }}</a>@endforeach
        <a class="side-link" href="{{ route('account','settings') }}">Account settings</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn secondary">Sign out</button></form>
    </aside>
    <div class="dash-main stack">
        @include('jordan.live.banner', ['heading' => $tabs[$tab] ?? 'Account settings', 'eyebrow' => $heading, 'scene' => 'workspace'])
        @isset($counts)<div class="grid">
            @foreach($counts as $label => $value)<article class="panel"><span class="muted">{{ $label }}</span><strong class="metric" @if($workspace==='admin') data-admin-metric="{{ $label }}" @endif>{{ $value }}</strong></article>@endforeach
        </div>@endisset
        @yield('workspace')
    </div>
</div>
@endsection
