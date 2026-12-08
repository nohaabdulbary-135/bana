<?php

use Illuminate\Support\Facades\Route;

// Health check; the admin panel lives at /admin (Filament).
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'status' => 'ok']));
