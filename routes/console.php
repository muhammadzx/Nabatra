<?php

use App\Models\User;
use App\Services\BookingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('jordan:admin {email}', function () {
    $data = [
        'email' => $this->argument('email'),
        'first_name' => $this->ask('First name'),
        'last_name' => $this->ask('Last name'),
        'password' => $this->secret('Password'),
    ];
    $validator = Validator::make($data, ['email' => 'required|email|unique:users,email|max:255',
        'first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:80',
        'password' => ['required', Password::min(12), 'max:255']]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    $user = new User($validator->validated());
    $user->forceFill(['role' => 'admin', 'status' => 'active'])->save();
    $this->info('Administrator created.');

    return 0;
})->purpose('Create an administrator with an interactive password prompt');

Artisan::command('jordan:settle', function (BookingService $bookings) {
    $bookings->completeAndSettle();
    $this->info('Booking completion and settlement updated.');
})->purpose('Complete ended bookings and settle eligible earnings');

Schedule::command('jordan:settle')->everyFiveMinutes()->withoutOverlapping();
