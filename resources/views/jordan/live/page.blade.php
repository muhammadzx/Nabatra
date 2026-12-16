@extends('jordan.layout')
@section('title', ($title ?? 'Jordan'). ' · Jordan Smart Tourism')
@section('content')
<main id="main" class="platform">
    @if($errors->any() && !request()->routeIs('admin') && !(request()->routeIs('provider') && request()->route('tab') === 'profile'))
        <div class="error-msg" role="alert"><strong>Check the following</strong><ul>
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul></div>
    @endif
    @yield('platform')
</main>
@endsection
