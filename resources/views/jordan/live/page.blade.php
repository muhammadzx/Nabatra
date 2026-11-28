@extends('jordan.layout')
@section('title', ($title ?? 'Jordan'). ' · Jordan Smart Tourism')
@section('content')
<main id="main" class="platform">
    @if(session('message')) <p class="notice" role="status">{{ session('message') }}</p> @endif
    @if($errors->any())
        <div class="error-msg" role="alert"><strong>Check the following</strong><ul>
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul></div>
    @endif
    @yield('platform')
</main>
@endsection
