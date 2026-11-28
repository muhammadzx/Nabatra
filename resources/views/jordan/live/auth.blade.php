@extends('jordan.live.page', ['title' => 'Account'])
@section('platform')
@include('jordan.live.banner', ['heading' => ['login'=>'Sign in','register'=>'Create your account','forgot'=>'Forgot password','reset'=>'Reset password'][$mode], 'eyebrow' => 'Jordan Smart Tourism'])
<div class="tabs"><a class="btn secondary" href="{{ route('login') }}">Sign in</a><a class="btn secondary" href="{{ route('register') }}">Create an account</a></div>
<form class="panel sheet stack" method="POST" action="{{ $mode === 'reset' ? request()->fullUrl() : route($mode.'.store') }}">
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
    <div class="actions"><button class="btn">{{ ['login'=>'Sign in','register'=>'Create account','forgot'=>'Send reset link','reset'=>'Update password'][$mode] }}</button>
        @if($mode === 'login')<a class="text-link" href="{{ route('forgot') }}">Forgot password?</a>@endif
    </div>
</form>
@endsection
