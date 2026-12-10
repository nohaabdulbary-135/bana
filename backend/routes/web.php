<?php

use App\Http\Controllers\ChatImageController;
use App\Http\Controllers\PrescriptionImageController;
use App\Http\Controllers\PublicPageController;
use Illuminate\Support\Facades\Route;

// Health check; the admin panel lives at /admin (Filament).
Route::get('/pages/{key}', PublicPageController::class)->name('pages.show');
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'status' => 'ok']));

Route::get('/admin/prescriptions/{prescription}/image', PrescriptionImageController::class)
    ->name('prescriptions.image');

Route::get('/admin/chat-images/{message}', ChatImageController::class)->name('chat.image');
