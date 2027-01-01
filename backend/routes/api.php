<?php

use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\LensController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PageController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/home', HomeController::class)->name('home');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
    Route::get('/lenses', [LensController::class, 'index'])->name('lenses.index');
    Route::post('/lenses/quote', [LensController::class, 'quote'])->name('lenses.quote');
    Route::get('/pages/{key}', [PageController::class, 'show'])->name('pages.show');

    // Phone login (SRS §8). The throttle is per IP; per-number limits live in the controller.
    Route::get('/auth/otp/channels', [OtpController::class, 'channels'])->name('auth.otp.channels');
    Route::prefix('auth')->name('auth.')->middleware('throttle:20,1')->group(function () {
        Route::post('/otp', [OtpController::class, 'send'])->name('otp.send');
        Route::post('/otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
    });

    // Called by the payment provider's server; see PaymentCallbackController.
    Route::post('/payments/{provider}/webhook', [PaymentCallbackController::class, 'webhook'])->whereIn('provider', ['tap'])->middleware('throttle:120,1,payment-webhook')->name('payments.webhook');

    Route::middleware('auth:customer')->group(function () {
        Route::get('/me', [MeController::class, 'show'])->name('me.show');
        Route::patch('/me', [MeController::class, 'update'])->name('me.update');
        Route::delete('/me', [MeController::class, 'destroy'])->name('me.destroy');
        Route::delete('/me/deletion-request', [MeController::class, 'keep'])->name('me.keep');
        Route::post('/auth/logout', [MeController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-all', [MeController::class, 'logoutEverywhere'])->name('auth.logout-all');

        Route::get('/me/addresses', [AddressController::class, 'index'])->name('addresses.index');
        Route::post('/me/addresses', [AddressController::class, 'store'])->name('addresses.store');
        Route::put('/me/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
        Route::delete('/me/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');

        Route::get('/me/prescriptions', [PrescriptionController::class, 'index'])->name('prescriptions.index');
        Route::post('/me/prescriptions', [PrescriptionController::class, 'store'])->name('prescriptions.store');
        Route::delete('/me/prescriptions/{prescription}', [PrescriptionController::class, 'destroy'])->name('prescriptions.destroy');
        Route::get('/me/prescriptions/{prescription}/image', [PrescriptionController::class, 'image'])->name('prescriptions.image');

        Route::get('/me/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/me/notifications/read', [NotificationController::class, 'read'])->name('notifications.read-all');
        Route::post('/me/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
        Route::post('/me/push-token', [NotificationController::class, 'storeToken'])->name('push-token.store');
        Route::delete('/me/push-token', [NotificationController::class, 'destroyToken'])->name('push-token.destroy');

        Route::get('/me/chat/staff', [ChatController::class, 'staff'])->name('chat.staff');
        Route::get('/me/chat', [ChatController::class, 'index'])->name('chat.index');
        Route::post('/me/chat/messages', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('chat.store');
        Route::get('/me/chat/messages/{message}/image', [ChatController::class, 'image'])->name('chat.image');

        Route::get('/me/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
        Route::put('/me/favorites/{product}', [FavoriteController::class, 'store'])->name('favorites.store');
        Route::delete('/me/favorites/{product}', [FavoriteController::class, 'destroy'])->name('favorites.destroy');

        Route::get('/checkout/options', [OrderController::class, 'options'])->name('checkout.options');
        Route::post('/checkout/availability', [OrderController::class, 'availability'])->middleware('throttle:60,1')->name('checkout.availability');
        Route::post('/checkout/coupon', [OrderController::class, 'coupon'])->middleware('throttle:30,1')->name('checkout.coupon');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{number}', [OrderController::class, 'show'])->name('orders.show');
        // Named counters: without a name, every throttled route shares one count per customer, and a busy checkout
        // would block the payment.
        Route::post('/orders/{number}/pay', [OrderController::class, 'pay'])->middleware('throttle:10,1,pay')->name('orders.pay');
        Route::post('/orders/{number}/pay/check', [OrderController::class, 'checkPayment'])->middleware('throttle:30,1,pay-check')->name('orders.pay.check');
        Route::post('/orders/{number}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    });
});
