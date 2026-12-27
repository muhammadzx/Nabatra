<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        if (! Auth::attempt($credentials + ['status' => 'active'], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'The supplied credentials could not be verified.']);
        }

        return $this->signedIn($request);
    }

    public function register(Request $request)
    {
        $values = $request->validate([
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(10), 'max:255'],
        ]);

        $user = User::create($values);
        Auth::login($user->refresh());

        return $this->signedIn($request);
    }

    private function signedIn(Request $request)
    {
        $request->session()->regenerate();
        $tokens = collect($request->session()->pull('trip_tokens', []))->map(fn ($token) => hash('sha256', $token))->all();
        if ($request->user()->role === 'tourist' && $tokens) {
            Trip::query()->whereNull('user_id')->whereIn('guest_token', $tokens)
                ->update(['user_id' => $request->user()->id, 'guest_token' => null]);
        }

        return redirect()->intended(route('account'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function forgot(Request $request)
    {
        $email = $request->validate(['email' => 'required|email|max:255'])['email'];
        $user = User::where('email', $email)->where('status', 'active')->first();
        if ($user) {
            $url = URL::temporarySignedRoute('password.reset', now()->addMinutes(30), [
                'user' => $user->id,
                'version' => $this->version($user),
            ]);
            Mail::raw("Use this link within 30 minutes to reset your Nabatra Smart Tourism password:\n".$url,
                fn ($mail) => $mail->to($user->email)->subject('Reset your Nabatra Smart Tourism password'));
        }

        return back()->with('message', 'If the address is registered, a password reset link will be sent.');
    }

    public function resetForm(User $user, string $version)
    {
        abort_unless($user->status === 'active' && hash_equals($this->version($user), $version), 403);

        return view('jordan.live.auth', ['mode' => 'reset']);
    }

    public function reset(Request $request, User $user, string $version)
    {
        $password = $request->validate(['password' => ['required', 'confirmed', Password::min(10), 'max:255']])['password'];
        DB::transaction(function () use ($user, $version, $password) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->status === 'active' && hash_equals($this->version($locked), $version), 403);
            $locked->forceFill(['password' => $password, 'remember_token' => null])->save();
        });

        return redirect()->route('login')->with('message', 'Your password was updated.');
    }

    private function version(User $user): string
    {
        return hash_hmac('sha256', $user->getAuthPassword(), config('app.key'));
    }
}
