<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LocationController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\LocationMediaController;
use App\Http\Controllers\Api\V1\PricingController;
use App\Http\Controllers\Api\V1\AvailabilityController;
use App\Http\Controllers\Api\V1\AttractionController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\BookingPaymentController;
use App\Http\Controllers\Api\V1\BookingPaymentAccessController;
use App\Http\Controllers\Api\V1\PayMongoWebhookController;
use App\Http\Controllers\Api\V1\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\StaffController as AdminStaffController;

Route::get('/health', [HealthController::class, 'index']);

Route::prefix('v1')->name('api.v1.')->group(function () {

    Route::get('/health', [HealthController::class, 'index'])
        ->name('health');

    Route::get('/locations', [LocationController::class, 'index'])
        ->name('locations.index');

    Route::get(
        '/locations/{location:slug}',
        [LocationController::class, 'show']
    )->name('locations.show');

    Route::get(
        '/locations/{location:slug}/rooms',
        [RoomController::class, 'index']
    )->name('rooms.index');

    Route::get(
        '/locations/{location:slug}/properties/{property}/rooms/{roomType}',
        [RoomController::class, 'show']
    )->name('rooms.show');

    Route::get(
        '/locations/{location:slug}/properties/{property}/rooms/{roomType}/pricing',
        [PricingController::class, 'quote']
    )->name('rooms.pricing');

    Route::post(
        '/availability/search',
        [AvailabilityController::class, 'search']
    )->name('availability.search');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', fn(Request $request) => $request->user());
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::post('/login', [AdminAuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login');

        Route::middleware(['auth:sanctum', 'admin'])->group(function () {
            Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
            Route::get('/me', [AdminAuthController::class, 'me'])->name('me');
            Route::get('/locations', [AdminDashboardController::class, 'locations'])
                ->middleware('can:locations.view')->name('locations');
            Route::get('/dashboard', [AdminDashboardController::class, 'index'])
                ->middleware('can:admin.dashboard.view')->name('dashboard');
            Route::get('/bookings', [AdminBookingController::class, 'index'])
                ->middleware('can:bookings.view')->name('bookings.index');
            Route::get('/bookings/{booking}/payments', [AdminPaymentController::class, 'index'])
                ->middleware('can:payments.view')->name('bookings.payments');
            Route::post('/payments/{payment}/review', [AdminPaymentController::class, 'review'])
                ->middleware('can:payments.review')->name('payments.review');
            Route::get('/payment-proofs/{proof}', [AdminPaymentController::class, 'proof'])
                ->middleware('can:payments.view')->name('payments.proof');
            Route::post('/payments/{payment}/refunds', [AdminPaymentController::class, 'refund'])
                ->middleware('can:payments.refund')->name('payments.refunds.store');
            Route::patch('/refunds/{refund}', [AdminPaymentController::class, 'processRefund'])
                ->middleware('can:payments.refund')->name('refunds.process');
            Route::get('/roles', [AdminStaffController::class, 'roles'])
                ->middleware('can:users.manage')->name('roles');
            Route::get('/staff', [AdminStaffController::class, 'index'])
                ->middleware('can:users.manage')->name('staff.index');
            Route::post('/staff', [AdminStaffController::class, 'store'])
                ->middleware('can:users.manage')->name('staff.store');
            Route::patch('/staff/{staff}', [AdminStaffController::class, 'update'])
                ->middleware('can:users.manage')->name('staff.update');
        });
    });

    Route::get('/attractions', [
        AttractionController::class,
        'index',
    ]);

    Route::get('/locations/{location}/attractions', [
        AttractionController::class,
        'byLocation',
    ]);

    Route::get('/locations/{location}/attractions/{attraction}', [
        AttractionController::class,
        'show',
    ]);

    Route::middleware([
        'auth:sanctum',
        'can:manage-media',
    ])->prefix('admin')->group(function () {

        Route::post(
            '/locations/{location:slug}/featured-image',
            [LocationMediaController::class, 'store']
        )->name('admin.locations.image.store');

        Route::delete(
            '/locations/{location:slug}/featured-image',
            [LocationMediaController::class, 'destroy']
        )->name('admin.locations.image.destroy');
    });

    Route::post('/webhooks/paymongo', PayMongoWebhookController::class)
        ->middleware('throttle:120,1')->name('webhooks.paymongo');

    Route::post('/bookings/{booking:reference}/payment-access-code', [BookingPaymentAccessController::class, 'sendCode'])
        ->middleware('throttle:3,1')->name('bookings.payment-access-code');
    Route::post('/bookings/{booking:reference}/payment-access-code/verify', [BookingPaymentAccessController::class, 'verifyCode'])
        ->middleware('throttle:5,1')->name('bookings.payment-access-code.verify');

    Route::middleware('booking-payment-access')->group(function () {
        Route::get('/bookings/{booking:reference}/payments', [BookingPaymentController::class, 'index'])
            ->middleware('throttle:30,1')->name('bookings.payments.index');
        Route::post('/bookings/{booking:reference}/payments', [BookingPaymentController::class, 'store'])
            ->middleware('throttle:10,1')->name('bookings.payments.store');
        Route::post('/bookings/{booking:reference}/payments/{payment}/proof', [BookingPaymentController::class, 'uploadProof'])
            ->middleware('throttle:10,1')->name('bookings.payments.proof.store');
        Route::get('/bookings/{booking:reference}/payments/{payment}/proof', [BookingPaymentController::class, 'showProof'])
            ->middleware('throttle:30,1')->name('bookings.payments.proof.show');
    });

    //Booking
    Route::post('/bookings', [BookingController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('bookings.store');
});
