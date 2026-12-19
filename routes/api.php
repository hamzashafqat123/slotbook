<?php

use App\Http\Controllers\Api\Admin\AdminBookingController;
use App\Http\Controllers\Api\Admin\AdminBusinessController;
use App\Http\Controllers\Api\Admin\AdminServiceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Middleware\EnsureIdempotency;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public: read
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('businesses/{business:slug}', [BusinessController::class, 'show'])->name('businesses.show');
        Route::get('businesses/{business:slug}/availability', AvailabilityController::class)->name('availability');
        Route::get('bookings/manage/{token}', [BookingController::class, 'showByToken'])->name('bookings.manage.show');
    });

    // Public: write (tighter limit)
    Route::middleware('throttle:bookings')->group(function (): void {
        Route::post('bookings', [BookingController::class, 'store'])->middleware(EnsureIdempotency::class)->name('bookings.store');
        Route::post('bookings/manage/{token}/cancel', [BookingController::class, 'cancelByToken'])->name('bookings.manage.cancel');
    });

    Route::post('auth/tokens', [AuthController::class, 'store'])->middleware('throttle:login')->name('auth.tokens.store');

    // Business admin (Sanctum bearer token)
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::delete('auth/tokens/current', [AuthController::class, 'destroy'])->name('auth.tokens.destroy');

        Route::prefix('admin')->name('admin.')->group(function (): void {
            Route::get('business', [AdminBusinessController::class, 'show'])->name('business.show');
            Route::patch('business', [AdminBusinessController::class, 'update'])->name('business.update');
            Route::put('business/opening-hours', [AdminBusinessController::class, 'updateHours'])->name('business.hours');

            Route::get('services', [AdminServiceController::class, 'index'])->name('services.index');
            Route::post('services', [AdminServiceController::class, 'store'])->name('services.store');
            Route::patch('services/{service}', [AdminServiceController::class, 'update'])->name('services.update');
            Route::delete('services/{service}', [AdminServiceController::class, 'destroy'])->name('services.destroy');

            Route::get('bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
            Route::patch('bookings/{booking}', [AdminBookingController::class, 'update'])->name('bookings.update');
        });
    });
});
