<?php

use App\Http\Controllers\Api\Admin\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('/overview', [DashboardController::class, 'overview'])->name('overview');
    Route::get('/evidence/{transaction}', [DashboardController::class, 'evidence'])->whereNumber('transaction');
    Route::get('/licenses/{profile}', [DashboardController::class, 'license'])->whereNumber('profile');
    Route::post('/notifications/read', [DashboardController::class, 'readNotifications']);
    Route::post('/manage/{kind}/{id?}', [DashboardController::class, 'save'])->whereNumber('id');
    Route::patch('/manage/{kind}/{id}', [DashboardController::class, 'save'])->whereNumber('id');
    Route::get('/users', [DashboardController::class, 'index'])->defaults('tab', 'users');
    Route::get('/applications', [DashboardController::class, 'index'])->defaults('tab', 'applications');
    Route::get('/providers', [DashboardController::class, 'index'])->defaults('tab', 'providers');
    Route::get('/categories', [DashboardController::class, 'index'])->defaults('tab', 'categories');
    Route::get('/destinations', [DashboardController::class, 'index'])->defaults('tab', 'destinations');
    Route::get('/services', [DashboardController::class, 'index'])->defaults('tab', 'services');
    Route::get('/orders', [DashboardController::class, 'index'])->defaults('tab', 'orders');
    Route::get('/bookings', [DashboardController::class, 'index'])->defaults('tab', 'bookings');
    Route::get('/payments', [DashboardController::class, 'index'])->defaults('tab', 'payments');
    Route::get('/invoices', [DashboardController::class, 'index'])->defaults('tab', 'invoices');
    Route::get('/refunds', [DashboardController::class, 'index'])->defaults('tab', 'refunds');
    Route::get('/compensation', [DashboardController::class, 'index'])->defaults('tab', 'compensation');
    Route::get('/earnings', [DashboardController::class, 'index'])->defaults('tab', 'earnings');
    Route::get('/settlements', [DashboardController::class, 'index'])->defaults('tab', 'settlements');
    Route::get('/penalties', [DashboardController::class, 'index'])->defaults('tab', 'penalties');
    Route::get('/objections', [DashboardController::class, 'index'])->defaults('tab', 'objections');
    Route::get('/posts', [DashboardController::class, 'index'])->defaults('tab', 'posts');
    Route::get('/comments', [DashboardController::class, 'index'])->defaults('tab', 'comments');
    Route::get('/reviews', [DashboardController::class, 'index'])->defaults('tab', 'reviews');
    Route::get('/notifications', [DashboardController::class, 'index'])->defaults('tab', 'notifications');
});
