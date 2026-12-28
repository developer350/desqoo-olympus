<?php

use App\Http\Controllers\Api\ItemCategoryApiController;
use App\Http\Controllers\Api\UnitApiController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\UnitController;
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
    Route::prefix('masters/item-categories')->name('masters.item-categories.')->group(function () {
        Route::get('/', [ItemCategoryController::class, 'index'])->name('index');
        Route::get('/create', [ItemCategoryController::class, 'create'])->name('create');
        Route::post('/', [ItemCategoryController::class, 'store'])->name('store');
        Route::post('/bulk', [ItemCategoryController::class, 'bulk'])->name('bulk');
        Route::get('/check-code', [ItemCategoryController::class, 'checkCode'])->name('check-code');
        Route::get('/export', [ItemCategoryController::class, 'export'])
            ->middleware('throttle:item-category-export')
            ->name('export');
        Route::get('/import/template', [ItemCategoryController::class, 'importTemplate'])
            ->middleware('throttle:item-category-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemCategoryController::class, 'importPreview'])
            ->middleware('throttle:item-category-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemCategoryController::class, 'importConfirm'])
            ->middleware('throttle:item-category-import')
            ->name('import.confirm');
        Route::get('/{itemCategory}', [ItemCategoryController::class, 'show'])
            ->whereNumber('itemCategory')
            ->name('show');
        Route::get('/{itemCategory}/edit', [ItemCategoryController::class, 'edit'])
            ->whereNumber('itemCategory')
            ->name('edit');
        Route::match(['put', 'patch'], '/{itemCategory}', [ItemCategoryController::class, 'update'])
            ->whereNumber('itemCategory')
            ->name('update');
        Route::delete('/{itemCategory}', [ItemCategoryController::class, 'destroy'])
            ->whereNumber('itemCategory')
            ->name('destroy');
        Route::patch('/{itemCategory}/status', [ItemCategoryController::class, 'toggleStatus'])
            ->whereNumber('itemCategory')
            ->name('toggle-status');
    });

    Route::prefix('api/item-categories')->name('api.item-categories.')->group(function () {
        Route::get('/', [ItemCategoryApiController::class, 'index'])->name('index');
        Route::post('/', [ItemCategoryApiController::class, 'store'])->name('store');
        Route::post('/bulk', [ItemCategoryApiController::class, 'bulk'])->name('bulk');
        Route::get('/tree', [ItemCategoryApiController::class, 'tree'])->name('tree');
        Route::get('/parents', [ItemCategoryApiController::class, 'parents'])->name('parents');
        Route::get('/export', [ItemCategoryApiController::class, 'export'])
            ->middleware('throttle:item-category-export')
            ->name('export');
        Route::get('/import/template', [ItemCategoryApiController::class, 'importTemplate'])
            ->middleware('throttle:item-category-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemCategoryApiController::class, 'importPreview'])
            ->middleware('throttle:item-category-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemCategoryApiController::class, 'importConfirm'])
            ->middleware('throttle:item-category-import')
            ->name('import.confirm');
        Route::get('/{itemCategory}', [ItemCategoryApiController::class, 'show'])
            ->whereNumber('itemCategory')
            ->name('show');
        Route::match(['put', 'patch'], '/{itemCategory}', [ItemCategoryApiController::class, 'update'])
            ->whereNumber('itemCategory')
            ->name('update');
        Route::delete('/{itemCategory}', [ItemCategoryApiController::class, 'destroy'])
            ->whereNumber('itemCategory')
            ->name('destroy');
        Route::get('/{itemCategory}/children', [ItemCategoryApiController::class, 'children'])
            ->whereNumber('itemCategory')
            ->name('children');
        Route::patch('/{itemCategory}/status', [ItemCategoryApiController::class, 'toggleStatus'])
            ->whereNumber('itemCategory')
            ->name('toggle-status');
    });

    Route::prefix('masters/units')->name('masters.units.')->group(function () {
        Route::get('/', [UnitController::class, 'index'])->name('index');
        Route::get('/create', [UnitController::class, 'create'])->name('create');
        Route::post('/', [UnitController::class, 'store'])->name('store');
        Route::post('/bulk', [UnitController::class, 'bulk'])
            ->middleware('throttle:unit-bulk')
            ->name('bulk');
        Route::get('/check-code', [UnitController::class, 'checkCode'])
            ->middleware('throttle:unit-check')
            ->name('check-code');
        Route::get('/check-symbol', [UnitController::class, 'checkSymbol'])
            ->middleware('throttle:unit-check')
            ->name('check-symbol');
        Route::get('/export', [UnitController::class, 'export'])
            ->middleware('throttle:unit-export')
            ->name('export');
        Route::get('/import/template', [UnitController::class, 'importTemplate'])
            ->middleware('throttle:unit-export')
            ->name('import.template');
        Route::post('/import/preview', [UnitController::class, 'importPreview'])
            ->middleware('throttle:unit-import')
            ->name('import.preview');
        Route::post('/import/confirm', [UnitController::class, 'importConfirm'])
            ->middleware('throttle:unit-import')
            ->name('import.confirm');
        Route::get('/{unit}', [UnitController::class, 'show'])
            ->whereNumber('unit')
            ->name('show');
        Route::get('/{unit}/edit', [UnitController::class, 'edit'])
            ->whereNumber('unit')
            ->name('edit');
        Route::match(['put', 'patch'], '/{unit}', [UnitController::class, 'update'])
            ->whereNumber('unit')
            ->name('update');
        Route::delete('/{unit}', [UnitController::class, 'destroy'])
            ->whereNumber('unit')
            ->name('destroy');
        Route::patch('/{unit}/status', [UnitController::class, 'toggleStatus'])
            ->whereNumber('unit')
            ->name('toggle-status');
    });

    Route::prefix('api/units')->name('api.units.')->group(function () {
        Route::get('/', [UnitApiController::class, 'index'])->name('index');
        Route::post('/', [UnitApiController::class, 'store'])
            ->middleware('throttle:unit-write')
            ->name('store');
        Route::post('/bulk', [UnitApiController::class, 'bulk'])
            ->middleware('throttle:unit-bulk')
            ->name('bulk');
        Route::get('/options', [UnitApiController::class, 'options'])->name('options');
        Route::get('/base-units', [UnitApiController::class, 'baseUnits'])->name('base-units');
        Route::post('/convert', [UnitApiController::class, 'convert'])
            ->middleware('throttle:unit-convert')
            ->name('convert');
        Route::get('/export', [UnitApiController::class, 'export'])
            ->middleware('throttle:unit-export')
            ->name('export');
        Route::get('/import/template', [UnitApiController::class, 'importTemplate'])
            ->middleware('throttle:unit-export')
            ->name('import.template');
        Route::post('/import/preview', [UnitApiController::class, 'importPreview'])
            ->middleware('throttle:unit-import')
            ->name('import.preview');
        Route::post('/import/confirm', [UnitApiController::class, 'importConfirm'])
            ->middleware('throttle:unit-import')
            ->name('import.confirm');
        Route::get('/{unit}', [UnitApiController::class, 'show'])
            ->whereNumber('unit')
            ->name('show');
        Route::match(['put', 'patch'], '/{unit}', [UnitApiController::class, 'update'])
            ->whereNumber('unit')
            ->middleware('throttle:unit-write')
            ->name('update');
        Route::delete('/{unit}', [UnitApiController::class, 'destroy'])
            ->whereNumber('unit')
            ->middleware('throttle:unit-write')
            ->name('destroy');
        Route::patch('/{unit}/status', [UnitApiController::class, 'toggleStatus'])
            ->whereNumber('unit')
            ->middleware('throttle:unit-write')
            ->name('toggle-status');
    });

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
