<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TripController;
use App\Http\Middleware\ActiveAccount;
use App\Services\DatabaseUploads;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/storage/{directory}/{file}', fn(string $directory, string $file) => DatabaseUploads::response($directory . '/' . $file))
    ->where(['directory' => 'destinations|community|provider-profile-photos|service-images', 'file' => '[a-zA-Z0-9._-]+']);
Route::view('/contact', 'jordan.live.contact')->name('contact');
Route::post('/contact', [\App\Http\Controllers\ContactController::class, 'store'])->middleware('throttle:6,1')->name('contact.store');
Route::view('/credits', 'jordan.credits')->name('credits');
Route::get('/destinations/{detail?}', [CatalogController::class, 'destinations'])->whereNumber('detail')->name('destinations');
Route::get('/marketplace/{detail?}', [CatalogController::class, 'market'])->whereNumber('detail')->name('marketplace');
Route::get('/marketplace/trip/{trip}/stop/{stop}/{replacement?}', [CatalogController::class, 'tripServices'])
    ->whereNumber(['trip', 'stop', 'replacement'])->name('marketplace.trip');
Route::prefix('planner')->group(function () {
    Route::get('/new', [TripController::class, 'index']);
    Route::get('/{trip?}', [TripController::class, 'index'])->whereNumber('trip')->name('planner');
    Route::post('/', [TripController::class, 'store'])->name('planner.store');
    Route::patch('/{trip}', [TripController::class, 'update'])->whereNumber('trip')->name('planner.update');
    Route::post('/{trip}/items/{item?}', [TripController::class, 'item'])->whereNumber(['trip', 'item'])->name('planner.items');
    Route::get('/{trip}/service-options/{service}/{editingItem?}', [TripController::class, 'serviceOptions'])
        ->whereNumber(['trip', 'service', 'editingItem'])->name('planner.service-options');
    Route::delete('/{trip}/items/{item}', [TripController::class, 'remove'])->whereNumber(['trip', 'item'])->name('planner.remove');
    Route::delete('/{trip}/regions/{item}', [TripController::class, 'removeRegion'])->whereNumber(['trip', 'item'])->name('planner.remove-region');
    Route::post('/{trip}/items/{item}/move', [TripController::class, 'move'])->whereNumber(['trip', 'item'])->name('planner.move');
});

Route::prefix('community')->group(function () {
    Route::get('/{post?}', [CommunityController::class, 'index'])->whereNumber('post')->name('community');
    Route::get('/profile/{author}', [CommunityController::class, 'profile'])->whereNumber('author')->name('community.profile');
});

Route::prefix('provider')->group(function () {
    Route::get('/apply/{type?}', [ProviderController::class, 'application'])->name('provider.apply');
    Route::get('/{type}', [ProviderController::class, 'application'])->where('type', 'business|guide|pending|rejected');
});

Route::redirect('/checkout', '/marketplace')->name('checkout.index');
Route::prefix('account')->group(function () {
    foreach (['login', 'register', 'forgot'] as $mode) {
        Route::view('/' . $mode, 'jordan.live.auth', ['mode' => $mode])->name($mode)->middleware('guest');
        Route::post('/' . $mode, [SessionController::class, $mode])->middleware(['guest', 'throttle:6,1'])->name($mode . '.store');
    }
    Route::get('/reset/{user}/{version}', [SessionController::class, 'resetForm'])->middleware(['signed', 'guest'])->name('password.reset');
    Route::post('/reset/{user}/{version}', [SessionController::class, 'reset'])->middleware(['signed', 'guest', 'throttle:6,1']);
});

Route::post('/account/logout', [SessionController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', ActiveAccount::class])->group(function () {
    Route::get('/account/{tab?}', [AccountController::class, 'index'])->name('account');
    Route::post('/account/settings', [AccountController::class, 'settings'])->name('account.settings');
    Route::post('/account/notifications/read', [AccountController::class, 'readNotifications'])->name('account.read');
    Route::get('/account/notifications/count', [AccountController::class, 'notificationCount'])->name('account.notification.count');
    Route::post('/account/notifications/{id}/open', [AccountController::class, 'openNotification'])->whereNumber('id')->name('account.notification.open');
    Route::post('/account/favorites/{kind}/{id}', [AccountController::class, 'favorite'])->whereNumber('id')->name('account.favorite');
    Route::post('/community/{parent?}', [CommunityController::class, 'store'])->whereNumber('parent')->middleware('throttle:20,1')->name('community.store');
    Route::post('/community/{post}/reaction', [CommunityController::class, 'react'])->whereNumber('post')->name('community.react');
    Route::post('/community/{post}/share', [CommunityController::class, 'share'])->whereNumber('post')->middleware('throttle:20,1')->name('community.share');
    Route::get('/checkout/{booking}', [BookingController::class, 'show'])->whereNumber('booking')->name('checkout');
    Route::post('/checkout/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking')->name('checkout.cancel');
    Route::get('/provider/license/{profile}', [ProviderController::class, 'license'])->whereNumber('profile')->name('provider.license');
    Route::get('/provider/license/{profile}/preview', [ProviderController::class, 'previewLicense'])->whereNumber('profile')->name('provider.license.preview');
});

Route::middleware(['auth', ActiveAccount::class . ':tourist'])->group(function () {
    Route::get('/checkout/service', [BookingController::class, 'preview'])->name('checkout.preview');
    Route::get('/checkout/trip/{trip}', [BookingController::class, 'preview'])->whereNumber('trip')->name('checkout.trip');
    Route::post('/checkout', [BookingController::class, 'store'])->name('checkout.store');
    Route::post('/checkout/{booking}/reschedule', [BookingController::class, 'reschedule'])->whereNumber('booking')->name('checkout.reschedule');
    Route::post('/checkout/{booking}/review', [BookingController::class, 'review'])->whereNumber('booking')->name('checkout.review');
    Route::post('/checkout/{booking}/objection', [BookingController::class, 'object'])->whereNumber('booking')->name('checkout.object');
    Route::post('/provider/apply', [ProviderController::class, 'apply'])->name('provider.submit');
});
Route::middleware(['auth', ActiveAccount::class . ':provider'])->prefix('provider')->group(function () {
    Route::get('/{tab?}', [ProviderController::class, 'index'])->name('provider');
    Route::post('/profile/photo', [ProviderController::class, 'updatePhoto'])->name('provider.profile.photo');
    Route::post('/manage/{kind}/{id?}', [ProviderController::class, 'save'])->whereNumber('id')->name('provider.save');
});
Route::middleware(['auth', ActiveAccount::class . ':admin'])->prefix('admin')->group(function () {
    Route::post('/contact/{id}', [AdminController::class, 'updateContact'])->whereNumber('id')->name('admin.contact.update');
    Route::get('/{tab?}', [AdminController::class, 'index'])->name('admin');
    Route::post('/manage/{kind}/{id?}', [AdminController::class, 'update'])->whereNumber('id')->name('admin.save');
    Route::get('/evidence/{transaction}', [AdminController::class, 'evidence'])->whereNumber('transaction')->name('admin.evidence');
});
