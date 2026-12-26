<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    // Main
    Route::get('/dashboard', DashboardController::class)
        ->name('dashboard');

    // Production (Orders, Pre-Production, Cutting Optimisation, Off-Cut Management, Planning, Scheduling, Shop Floor)

    // Quality & Packing (Quality Control, Packing & Labelling)

    // Inventory (Production Inventory)

    // Analytics (Production Reports)

    // Configuration (Masters, Machine Maintenance, User Management)
    Route::resource('users', UserController::class)->except(['create', 'show', 'edit']);
    Route::post('/users/bulk', [UserController::class, 'bulk'])
        ->middleware('throttle:admin-bulk-users')
        ->name('users.bulk');
    Route::post('/users/{user}/send-reset-link', [UserController::class, 'sendResetLink'])
        ->middleware('throttle:admin-reset-link')
        ->name('users.send-reset-link');

    // Session
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
