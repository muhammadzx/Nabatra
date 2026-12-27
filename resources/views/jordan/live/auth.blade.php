@extends('jordan.live.page', ['title' => 'Account'])
@section('platform')
@php
    $authHeading = ['login'=>'Sign in','register'=>'Create your account','forgot'=>'Forgot password','reset'=>'Reset password'][$mode];
@endphp
<div class="auth-layout">
    <section class="auth-visual" aria-label="Discover Jordan">
        <img src="{{ asset('jordan/assets/jerash.webp') }}" alt="Ancient columns and ruins in Jerash" fetchpriority="high">
        <div class="auth-visual__shade"></div>
        <div class="auth-visual__copy">
            <p>Nabatra Smart Tourism</p>
            <h1>{{ $authHeading }}</h1>
            <span>Discover more. Travel deeper.</span>
        </div>
    </section>
    <section class="auth-content" aria-label="Account form">
        <div class="auth-tabs" aria-label="Account access">
            <a class="btn secondary" href="{{ route('login') }}" @if($mode === 'login') aria-current="page" @endif>Sign in</a>
            <a class="btn secondary" href="{{ route('register') }}" @if($mode === 'register') aria-current="page" @endif>Create an account</a>
        </div>
        <form class="panel sheet stack auth-form" method="POST" action="{{ $mode === 'reset' ? request()->fullUrl() : route($mode.'.store') }}">
            @csrf
            @if($mode === 'register')
                <label>First name<input name="first_name" required maxlength="80" autocomplete="given-name" value="{{ old('first_name') }}"></label>
                <label>Last name<input name="last_name" required maxlength="80" autocomplete="family-name" value="{{ old('last_name') }}"></label>
            @endif
            @if($mode !== 'reset')<label>Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label>@endif
            @if($mode !== 'forgot')
                <label>Password<input type="password" name="password" required maxlength="255" @if($mode !== 'login') minlength="10" @endif autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}"></label>
            @endif
            @if(in_array($mode, ['register','reset']))
                <label>Confirm password<input type="password" name="password_confirmation" required minlength="10" maxlength="255" autocomplete="new-password"></label>
            @endif
            @if($mode === 'login')
                <div class="checks"><label><input type="checkbox" name="remember" value="1"> Remember me</label></div>
            @endif
            <div class="auth-form__actions"><button class="btn">{{ ['login'=>'Sign in','register'=>'Create account','forgot'=>'Send reset link','reset'=>'Update password'][$mode] }}</button>
                @if($mode === 'login')<a class="text-link" href="{{ route('forgot') }}">Forgot password?</a>@endif
            </div>
        </form>
    </section>
</div>
@endsection
