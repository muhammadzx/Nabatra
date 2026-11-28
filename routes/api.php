<?php

use App\Http\Controllers\Api\Admin\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->name('api.admin.')->group(function () {
    Route::get('/overview', [DashboardController::class, 'overview'])->name('overview');
    Route::get('/evidence/{transaction}', [DashboardController::class, 'evidence'])->whereNumber('transaction');
    Route::get('/licenses/{profile}', [DashboardController::class, 'license'])->whereNumber('profile');
    Route::post('/notifications/read', [DashboardController::class, 'readNotifications']);
    Route::post('/manage/{kind}/{id?}', [DashboardController::class, 'save'])->whereNumber('id');
    Route::patch('/manage/{kind}/{id}', [DashboardController::class, 'save'])->whereNumber('id');
    Route::get('/{tab}', [DashboardController::class, 'index'])->whereIn('tab', [
        'users','applications','providers','categories','destinations','services','orders','bookings','payments','invoices',
        'refunds','compensation','earnings','settlements','penalties','objections','posts','comments','reviews','notifications',
    ]);
});
