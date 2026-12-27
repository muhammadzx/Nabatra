<form class="panel sheet stack account-settings-form" method="POST" action="{{ route('account.settings') }}">@csrf
    <label>First name<input name="first_name" value="{{ old('first_name', auth()->user()->first_name) }}" required maxlength="80"></label>
    <label>Last name<input name="last_name" value="{{ old('last_name', auth()->user()->last_name) }}" required maxlength="80"></label>
    <label>Country or region<input name="nationality" value="{{ old('nationality', auth()->user()->nationality) }}" maxlength="80"></label>
    <label>Phone<input name="phone" value="{{ old('phone', auth()->user()->phone) }}" maxlength="30"></label>
    <div><button class="btn">Save settings</button></div>
</form>
