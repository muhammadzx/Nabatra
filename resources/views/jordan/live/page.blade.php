@extends('jordan.layout')
@section('title', ($title ?? 'Jordan'). ' · Jordan Smart Tourism')
@section('content')
<main id="main" class="platform">
    @yield('platform')
</main>
@endsection
