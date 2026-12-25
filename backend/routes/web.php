<?php

use App\Http\Controllers\ChatImageController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\PrescriptionImageController;
use App\Http\Controllers\PublicPageController;
use Illuminate\Support\Facades\Route;

// Health check; the admin panel lives at /admin (Filament).
Route::get('/pages/{key}', PublicPageController::class)->name('pages.show');
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'status' => 'ok']));

// The customer's browser comes back here from the payment page.
Route::get('/payments/{provider}/return/{target}', [PaymentCallbackController::class, 'back'])
    ->whereIn('provider', ['tap'])->whereIn('target', ['app', 'web'])->middleware('throttle:60,1,payment-return')->name('payments.return');

Route::get('/admin/prescriptions/{prescription}/image', PrescriptionImageController::class)
    ->name('prescriptions.image');

Route::get('/admin/chat-images/{message}', ChatImageController::class)->name('chat.image');
