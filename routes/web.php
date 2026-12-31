<?php

use App\Http\Controllers\Api\ItemApiController;
use App\Http\Controllers\Api\SerialNumberApiController;
use App\Http\Controllers\Api\ItemCategoryApiController;
use App\Http\Controllers\Api\ItemTypeApiController;
use App\Http\Controllers\Api\RackApiController;
use App\Http\Controllers\Api\StockStatusApiController;
use App\Http\Controllers\Api\StorageLocationApiController;
use App\Http\Controllers\Api\UnitApiController;
use App\Http\Controllers\Api\WarehouseApiController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\SerialNumberController;
use App\Http\Controllers\ItemTypeController;
use App\Http\Controllers\RackController;
use App\Http\Controllers\StockStatusController;
use App\Http\Controllers\StorageLocationController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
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

    Route::prefix('masters/warehouses')->name('masters.warehouses.')->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('/create', [WarehouseController::class, 'create'])->name('create');
        Route::post('/', [WarehouseController::class, 'store'])
            ->middleware('throttle:warehouse-write')
            ->name('store');
        Route::post('/bulk', [WarehouseController::class, 'bulk'])
            ->middleware('throttle:warehouse-bulk')
            ->name('bulk');
        Route::get('/check-code', [WarehouseController::class, 'checkCode'])
            ->middleware('throttle:warehouse-check')
            ->name('check-code');
        Route::get('/check-name', [WarehouseController::class, 'checkName'])
            ->middleware('throttle:warehouse-check')
            ->name('check-name');
        Route::get('/export', [WarehouseController::class, 'export'])
            ->middleware('throttle:warehouse-export')
            ->name('export');
        Route::get('/import/template', [WarehouseController::class, 'importTemplate'])
            ->middleware('throttle:warehouse-export')
            ->name('import.template');
        Route::post('/import/preview', [WarehouseController::class, 'importPreview'])
            ->middleware('throttle:warehouse-import')
            ->name('import.preview');
        Route::post('/import/confirm', [WarehouseController::class, 'importConfirm'])
            ->middleware('throttle:warehouse-import')
            ->name('import.confirm');
        Route::get('/{warehouse}', [WarehouseController::class, 'show'])
            ->whereNumber('warehouse')
            ->name('show');
        Route::get('/{warehouse}/edit', [WarehouseController::class, 'edit'])
            ->whereNumber('warehouse')
            ->name('edit');
        Route::match(['put', 'patch'], '/{warehouse}', [WarehouseController::class, 'update'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('update');
        Route::delete('/{warehouse}', [WarehouseController::class, 'destroy'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('destroy');
        Route::patch('/{warehouse}/status', [WarehouseController::class, 'toggleStatus'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('toggle-status');
        Route::post('/{warehouse}/storage-locations', [WarehouseController::class, 'storeStorageLocation'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.store');
        Route::match(['put', 'patch'], '/{warehouse}/storage-locations/{storageLocation}', [WarehouseController::class, 'updateStorageLocation'])
            ->whereNumber(['warehouse', 'storageLocation'])
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.update');
        Route::delete('/{warehouse}/storage-locations/{storageLocation}', [WarehouseController::class, 'destroyStorageLocation'])
            ->whereNumber(['warehouse', 'storageLocation'])
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.destroy');
        Route::post('/{warehouse}/racks', [WarehouseController::class, 'storeRack'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('racks.store');
        Route::match(['put', 'patch'], '/{warehouse}/racks/{rack}', [WarehouseController::class, 'updateRack'])
            ->whereNumber(['warehouse', 'rack'])
            ->middleware('throttle:warehouse-write')
            ->name('racks.update');
        Route::delete('/{warehouse}/racks/{rack}', [WarehouseController::class, 'destroyRack'])
            ->whereNumber(['warehouse', 'rack'])
            ->middleware('throttle:warehouse-write')
            ->name('racks.destroy');
    });

    Route::prefix('api/warehouses')->name('api.warehouses.')->group(function () {
        Route::get('/', [WarehouseApiController::class, 'index'])->name('index');
        Route::post('/', [WarehouseApiController::class, 'store'])
            ->middleware('throttle:warehouse-write')
            ->name('store');
        Route::post('/bulk', [WarehouseApiController::class, 'bulk'])
            ->middleware('throttle:warehouse-bulk')
            ->name('bulk');
        Route::get('/options', [WarehouseApiController::class, 'options'])->name('options');
        Route::get('/export', [WarehouseApiController::class, 'export'])
            ->middleware('throttle:warehouse-export')
            ->name('export');
        Route::get('/import/template', [WarehouseApiController::class, 'importTemplate'])
            ->middleware('throttle:warehouse-export')
            ->name('import.template');
        Route::post('/import/preview', [WarehouseApiController::class, 'importPreview'])
            ->middleware('throttle:warehouse-import')
            ->name('import.preview');
        Route::post('/import/confirm', [WarehouseApiController::class, 'importConfirm'])
            ->middleware('throttle:warehouse-import')
            ->name('import.confirm');
        Route::get('/{warehouse}', [WarehouseApiController::class, 'show'])
            ->whereNumber('warehouse')
            ->name('show');
        Route::match(['put', 'patch'], '/{warehouse}', [WarehouseApiController::class, 'update'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('update');
        Route::delete('/{warehouse}', [WarehouseApiController::class, 'destroy'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('destroy');
        Route::patch('/{warehouse}/status', [WarehouseApiController::class, 'toggleStatus'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('toggle-status');
        Route::get('/{warehouse}/storage-locations', [WarehouseApiController::class, 'storageLocations'])
            ->whereNumber('warehouse')
            ->name('storage-locations.index');
        Route::post('/{warehouse}/storage-locations', [WarehouseApiController::class, 'storeStorageLocation'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.store');
        Route::match(['put', 'patch'], '/{warehouse}/storage-locations/{storageLocation}', [WarehouseApiController::class, 'updateStorageLocation'])
            ->whereNumber(['warehouse', 'storageLocation'])
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.update');
        Route::delete('/{warehouse}/storage-locations/{storageLocation}', [WarehouseApiController::class, 'destroyStorageLocation'])
            ->whereNumber(['warehouse', 'storageLocation'])
            ->middleware('throttle:warehouse-write')
            ->name('storage-locations.destroy');
        Route::get('/{warehouse}/racks', [WarehouseApiController::class, 'racks'])
            ->whereNumber('warehouse')
            ->name('racks.index');
        Route::post('/{warehouse}/racks', [WarehouseApiController::class, 'storeRack'])
            ->whereNumber('warehouse')
            ->middleware('throttle:warehouse-write')
            ->name('racks.store');
        Route::match(['put', 'patch'], '/{warehouse}/racks/{rack}', [WarehouseApiController::class, 'updateRack'])
            ->whereNumber(['warehouse', 'rack'])
            ->middleware('throttle:warehouse-write')
            ->name('racks.update');
        Route::delete('/{warehouse}/racks/{rack}', [WarehouseApiController::class, 'destroyRack'])
            ->whereNumber(['warehouse', 'rack'])
            ->middleware('throttle:warehouse-write')
            ->name('racks.destroy');
        Route::get('/{warehouse}/activity-logs', [WarehouseApiController::class, 'activityLogs'])
            ->whereNumber('warehouse')
            ->name('activity-logs.index');
    });

    Route::prefix('masters/storage-locations')->name('masters.storage-locations.')->group(function () {
        Route::get('/', [StorageLocationController::class, 'index'])->name('index');
        Route::get('/create', [StorageLocationController::class, 'create'])->name('create');
        Route::post('/', [StorageLocationController::class, 'store'])
            ->middleware('throttle:storage-location-write')
            ->name('store');
        Route::post('/bulk', [StorageLocationController::class, 'bulk'])
            ->middleware('throttle:storage-location-bulk')
            ->name('bulk');
        Route::get('/check-code', [StorageLocationController::class, 'checkCode'])
            ->middleware('throttle:storage-location-check')
            ->name('check-code');
        Route::get('/export', [StorageLocationController::class, 'export'])
            ->middleware('throttle:storage-location-export')
            ->name('export');
        Route::get('/import/template', [StorageLocationController::class, 'importTemplate'])
            ->middleware('throttle:storage-location-export')
            ->name('import.template');
        Route::post('/import/preview', [StorageLocationController::class, 'importPreview'])
            ->middleware('throttle:storage-location-import')
            ->name('import.preview');
        Route::post('/import/confirm', [StorageLocationController::class, 'importConfirm'])
            ->middleware('throttle:storage-location-import')
            ->name('import.confirm');
        Route::get('/{storageLocation}', [StorageLocationController::class, 'show'])
            ->whereNumber('storageLocation')
            ->name('show');
        Route::get('/{storageLocation}/edit', [StorageLocationController::class, 'edit'])
            ->whereNumber('storageLocation')
            ->name('edit');
        Route::match(['put', 'patch'], '/{storageLocation}', [StorageLocationController::class, 'update'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('update');
        Route::delete('/{storageLocation}', [StorageLocationController::class, 'destroy'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('destroy');
        Route::patch('/{storageLocation}/status', [StorageLocationController::class, 'toggleStatus'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('toggle-status');
        Route::post('/{storageLocation}/racks', [StorageLocationController::class, 'storeRack'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('racks.store');
        Route::delete('/{storageLocation}/racks/{rack}', [StorageLocationController::class, 'destroyRack'])
            ->whereNumber(['storageLocation', 'rack'])
            ->middleware('throttle:storage-location-write')
            ->name('racks.destroy');
    });

    Route::prefix('api/storage-locations')->name('api.storage-locations.')->group(function () {
        Route::get('/', [StorageLocationApiController::class, 'index'])->name('index');
        Route::post('/', [StorageLocationApiController::class, 'store'])
            ->middleware('throttle:storage-location-write')
            ->name('store');
        Route::post('/bulk', [StorageLocationApiController::class, 'bulk'])
            ->middleware('throttle:storage-location-bulk')
            ->name('bulk');
        Route::get('/options', [StorageLocationApiController::class, 'options'])->name('options');
        Route::get('/parents', [StorageLocationApiController::class, 'parents'])->name('parents');
        Route::get('/export', [StorageLocationApiController::class, 'export'])
            ->middleware('throttle:storage-location-export')
            ->name('export');
        Route::get('/import/template', [StorageLocationApiController::class, 'importTemplate'])
            ->middleware('throttle:storage-location-export')
            ->name('import.template');
        Route::post('/import/preview', [StorageLocationApiController::class, 'importPreview'])
            ->middleware('throttle:storage-location-import')
            ->name('import.preview');
        Route::post('/import/confirm', [StorageLocationApiController::class, 'importConfirm'])
            ->middleware('throttle:storage-location-import')
            ->name('import.confirm');
        Route::get('/{storageLocation}', [StorageLocationApiController::class, 'show'])
            ->whereNumber('storageLocation')
            ->name('show');
        Route::match(['put', 'patch'], '/{storageLocation}', [StorageLocationApiController::class, 'update'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('update');
        Route::delete('/{storageLocation}', [StorageLocationApiController::class, 'destroy'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('destroy');
        Route::patch('/{storageLocation}/status', [StorageLocationApiController::class, 'toggleStatus'])
            ->whereNumber('storageLocation')
            ->middleware('throttle:storage-location-write')
            ->name('toggle-status');
        Route::get('/{storageLocation}/children', [StorageLocationApiController::class, 'children'])
            ->whereNumber('storageLocation')
            ->name('children');
        Route::get('/{storageLocation}/racks', [StorageLocationApiController::class, 'racks'])
            ->whereNumber('storageLocation')
            ->name('racks.index');
        Route::get('/{storageLocation}/activity-logs', [StorageLocationApiController::class, 'activityLogs'])
            ->whereNumber('storageLocation')
            ->name('activity-logs.index');
    });

    Route::prefix('masters/racks')->name('masters.racks.')->group(function () {
        Route::get('/', [RackController::class, 'index'])->name('index');
        Route::get('/create', [RackController::class, 'create'])->name('create');
        Route::post('/', [RackController::class, 'store'])
            ->middleware('throttle:rack-write')
            ->name('store');
        Route::post('/bulk', [RackController::class, 'bulk'])
            ->middleware('throttle:rack-bulk')
            ->name('bulk');
        Route::get('/check-code', [RackController::class, 'checkCode'])
            ->middleware('throttle:rack-check')
            ->name('check-code');
        Route::get('/export', [RackController::class, 'export'])
            ->middleware('throttle:rack-export')
            ->name('export');
        Route::get('/import/template', [RackController::class, 'importTemplate'])
            ->middleware('throttle:rack-export')
            ->name('import.template');
        Route::post('/import/preview', [RackController::class, 'importPreview'])
            ->middleware('throttle:rack-import')
            ->name('import.preview');
        Route::post('/import/confirm', [RackController::class, 'importConfirm'])
            ->middleware('throttle:rack-import')
            ->name('import.confirm');
        Route::get('/{rack}', [RackController::class, 'show'])
            ->whereNumber('rack')
            ->name('show');
        Route::get('/{rack}/edit', [RackController::class, 'edit'])
            ->whereNumber('rack')
            ->name('edit');
        Route::match(['put', 'patch'], '/{rack}', [RackController::class, 'update'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('update');
        Route::delete('/{rack}', [RackController::class, 'destroy'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('destroy');
        Route::patch('/{rack}/status', [RackController::class, 'toggleStatus'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('toggle-status');
        Route::post('/{rack}/shelves', [RackController::class, 'storeShelf'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('shelves.store');
        Route::match(['put', 'patch'], '/{rack}/shelves/{shelf}', [RackController::class, 'updateShelf'])
            ->whereNumber(['rack', 'shelf'])
            ->middleware('throttle:rack-write')
            ->name('shelves.update');
        Route::delete('/{rack}/shelves/{shelf}', [RackController::class, 'destroyShelf'])
            ->whereNumber(['rack', 'shelf'])
            ->middleware('throttle:rack-write')
            ->name('shelves.destroy');
        Route::post('/{rack}/bins', [RackController::class, 'storeBin'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('bins.store');
        Route::match(['put', 'patch'], '/{rack}/bins/{bin}', [RackController::class, 'updateBin'])
            ->whereNumber(['rack', 'bin'])
            ->middleware('throttle:rack-write')
            ->name('bins.update');
        Route::delete('/{rack}/bins/{bin}', [RackController::class, 'destroyBin'])
            ->whereNumber(['rack', 'bin'])
            ->middleware('throttle:rack-write')
            ->name('bins.destroy');
    });

    Route::prefix('api/racks')->name('api.racks.')->group(function () {
        Route::get('/', [RackApiController::class, 'index'])->name('index');
        Route::post('/', [RackApiController::class, 'store'])
            ->middleware('throttle:rack-write')
            ->name('store');
        Route::post('/bulk', [RackApiController::class, 'bulk'])
            ->middleware('throttle:rack-bulk')
            ->name('bulk');
        Route::get('/options', [RackApiController::class, 'options'])->name('options');
        Route::get('/export', [RackApiController::class, 'export'])
            ->middleware('throttle:rack-export')
            ->name('export');
        Route::get('/import/template', [RackApiController::class, 'importTemplate'])
            ->middleware('throttle:rack-export')
            ->name('import.template');
        Route::post('/import/preview', [RackApiController::class, 'importPreview'])
            ->middleware('throttle:rack-import')
            ->name('import.preview');
        Route::post('/import/confirm', [RackApiController::class, 'importConfirm'])
            ->middleware('throttle:rack-import')
            ->name('import.confirm');
        Route::get('/{rack}', [RackApiController::class, 'show'])
            ->whereNumber('rack')
            ->name('show');
        Route::match(['put', 'patch'], '/{rack}', [RackApiController::class, 'update'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('update');
        Route::delete('/{rack}', [RackApiController::class, 'destroy'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('destroy');
        Route::patch('/{rack}/status', [RackApiController::class, 'toggleStatus'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('toggle-status');
        Route::get('/{rack}/shelves', [RackApiController::class, 'shelves'])
            ->whereNumber('rack')
            ->name('shelves.index');
        Route::post('/{rack}/shelves', [RackApiController::class, 'storeShelf'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('shelves.store');
        Route::match(['put', 'patch'], '/{rack}/shelves/{shelf}', [RackApiController::class, 'updateShelf'])
            ->whereNumber(['rack', 'shelf'])
            ->middleware('throttle:rack-write')
            ->name('shelves.update');
        Route::delete('/{rack}/shelves/{shelf}', [RackApiController::class, 'destroyShelf'])
            ->whereNumber(['rack', 'shelf'])
            ->middleware('throttle:rack-write')
            ->name('shelves.destroy');
        Route::get('/{rack}/bins', [RackApiController::class, 'bins'])
            ->whereNumber('rack')
            ->name('bins.index');
        Route::post('/{rack}/bins', [RackApiController::class, 'storeBin'])
            ->whereNumber('rack')
            ->middleware('throttle:rack-write')
            ->name('bins.store');
        Route::match(['put', 'patch'], '/{rack}/bins/{bin}', [RackApiController::class, 'updateBin'])
            ->whereNumber(['rack', 'bin'])
            ->middleware('throttle:rack-write')
            ->name('bins.update');
        Route::delete('/{rack}/bins/{bin}', [RackApiController::class, 'destroyBin'])
            ->whereNumber(['rack', 'bin'])
            ->middleware('throttle:rack-write')
            ->name('bins.destroy');
        Route::get('/{rack}/activity-logs', [RackApiController::class, 'activityLogs'])
            ->whereNumber('rack')
            ->name('activity-logs.index');
    });

    Route::prefix('masters/stock-statuses')->name('masters.stock-statuses.')->group(function () {
        Route::get('/', [StockStatusController::class, 'index'])->name('index');
        Route::get('/create', [StockStatusController::class, 'create'])->name('create');
        Route::post('/', [StockStatusController::class, 'store'])
            ->middleware('throttle:stock-status-write')
            ->name('store');
        Route::post('/bulk', [StockStatusController::class, 'bulk'])
            ->middleware('throttle:stock-status-bulk')
            ->name('bulk');
        Route::get('/check-code', [StockStatusController::class, 'checkCode'])
            ->middleware('throttle:stock-status-check')
            ->name('check-code');
        Route::get('/check-name', [StockStatusController::class, 'checkName'])
            ->middleware('throttle:stock-status-check')
            ->name('check-name');
        Route::get('/export', [StockStatusController::class, 'export'])
            ->middleware('throttle:stock-status-export')
            ->name('export');
        Route::get('/import/template', [StockStatusController::class, 'importTemplate'])
            ->middleware('throttle:stock-status-export')
            ->name('import.template');
        Route::post('/import/preview', [StockStatusController::class, 'importPreview'])
            ->middleware('throttle:stock-status-import')
            ->name('import.preview');
        Route::post('/import/confirm', [StockStatusController::class, 'importConfirm'])
            ->middleware('throttle:stock-status-import')
            ->name('import.confirm');
        Route::get('/{stockStatus}', [StockStatusController::class, 'show'])
            ->whereNumber('stockStatus')
            ->name('show');
        Route::get('/{stockStatus}/edit', [StockStatusController::class, 'edit'])
            ->whereNumber('stockStatus')
            ->name('edit');
        Route::match(['put', 'patch'], '/{stockStatus}', [StockStatusController::class, 'update'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('update');
        Route::delete('/{stockStatus}', [StockStatusController::class, 'destroy'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('destroy');
        Route::patch('/{stockStatus}/status', [StockStatusController::class, 'toggleStatus'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('toggle-status');
    });

    Route::prefix('api/stock-statuses')->name('api.stock-statuses.')->group(function () {
        Route::get('/', [StockStatusApiController::class, 'index'])->name('index');
        Route::post('/', [StockStatusApiController::class, 'store'])
            ->middleware('throttle:stock-status-write')
            ->name('store');
        Route::post('/bulk', [StockStatusApiController::class, 'bulk'])
            ->middleware('throttle:stock-status-bulk')
            ->name('bulk');
        Route::get('/options', [StockStatusApiController::class, 'options'])->name('options');
        Route::get('/export', [StockStatusApiController::class, 'export'])
            ->middleware('throttle:stock-status-export')
            ->name('export');
        Route::get('/import/template', [StockStatusApiController::class, 'importTemplate'])
            ->middleware('throttle:stock-status-export')
            ->name('import.template');
        Route::post('/import/preview', [StockStatusApiController::class, 'importPreview'])
            ->middleware('throttle:stock-status-import')
            ->name('import.preview');
        Route::post('/import/confirm', [StockStatusApiController::class, 'importConfirm'])
            ->middleware('throttle:stock-status-import')
            ->name('import.confirm');
        Route::get('/{stockStatus}', [StockStatusApiController::class, 'show'])
            ->whereNumber('stockStatus')
            ->name('show');
        Route::match(['put', 'patch'], '/{stockStatus}', [StockStatusApiController::class, 'update'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('update');
        Route::delete('/{stockStatus}', [StockStatusApiController::class, 'destroy'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('destroy');
        Route::patch('/{stockStatus}/status', [StockStatusApiController::class, 'toggleStatus'])
            ->whereNumber('stockStatus')
            ->middleware('throttle:stock-status-write')
            ->name('toggle-status');
        Route::get('/{stockStatus}/activity-logs', [StockStatusApiController::class, 'activityLogs'])
            ->whereNumber('stockStatus')
            ->name('activity-logs.index');
    });

    Route::prefix('masters/item-types')->name('masters.item-types.')->group(function () {
        Route::get('/', [ItemTypeController::class, 'index'])->name('index');
        Route::get('/create', [ItemTypeController::class, 'create'])->name('create');
        Route::post('/', [ItemTypeController::class, 'store'])
            ->middleware('throttle:item-type-write')
            ->name('store');
        Route::post('/bulk', [ItemTypeController::class, 'bulk'])
            ->middleware('throttle:item-type-bulk')
            ->name('bulk');
        Route::get('/check-code', [ItemTypeController::class, 'checkCode'])
            ->middleware('throttle:item-type-check')
            ->name('check-code');
        Route::get('/check-name', [ItemTypeController::class, 'checkName'])
            ->middleware('throttle:item-type-check')
            ->name('check-name');
        Route::get('/export', [ItemTypeController::class, 'export'])
            ->middleware('throttle:item-type-export')
            ->name('export');
        Route::get('/import/template', [ItemTypeController::class, 'importTemplate'])
            ->middleware('throttle:item-type-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemTypeController::class, 'importPreview'])
            ->middleware('throttle:item-type-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemTypeController::class, 'importConfirm'])
            ->middleware('throttle:item-type-import')
            ->name('import.confirm');
        Route::get('/{itemType}', [ItemTypeController::class, 'show'])
            ->whereNumber('itemType')
            ->name('show');
        Route::get('/{itemType}/edit', [ItemTypeController::class, 'edit'])
            ->whereNumber('itemType')
            ->name('edit');
        Route::match(['put', 'patch'], '/{itemType}', [ItemTypeController::class, 'update'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('update');
        Route::delete('/{itemType}', [ItemTypeController::class, 'destroy'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('destroy');
        Route::patch('/{itemType}/status', [ItemTypeController::class, 'toggleStatus'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('toggle-status');
    });

    Route::prefix('api/item-types')->name('api.item-types.')->group(function () {
        Route::get('/', [ItemTypeApiController::class, 'index'])->name('index');
        Route::post('/', [ItemTypeApiController::class, 'store'])
            ->middleware('throttle:item-type-write')
            ->name('store');
        Route::post('/bulk', [ItemTypeApiController::class, 'bulk'])
            ->middleware('throttle:item-type-bulk')
            ->name('bulk');
        Route::get('/options', [ItemTypeApiController::class, 'options'])->name('options');
        Route::get('/export', [ItemTypeApiController::class, 'export'])
            ->middleware('throttle:item-type-export')
            ->name('export');
        Route::get('/import/template', [ItemTypeApiController::class, 'importTemplate'])
            ->middleware('throttle:item-type-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemTypeApiController::class, 'importPreview'])
            ->middleware('throttle:item-type-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemTypeApiController::class, 'importConfirm'])
            ->middleware('throttle:item-type-import')
            ->name('import.confirm');
        Route::get('/{itemType}', [ItemTypeApiController::class, 'show'])
            ->whereNumber('itemType')
            ->name('show');
        Route::match(['put', 'patch'], '/{itemType}', [ItemTypeApiController::class, 'update'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('update');
        Route::delete('/{itemType}', [ItemTypeApiController::class, 'destroy'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('destroy');
        Route::patch('/{itemType}/status', [ItemTypeApiController::class, 'toggleStatus'])
            ->whereNumber('itemType')
            ->middleware('throttle:item-type-write')
            ->name('toggle-status');
        Route::get('/{itemType}/activity-logs', [ItemTypeApiController::class, 'activityLogs'])
            ->whereNumber('itemType')
            ->name('activity-logs.index');
    });

    Route::prefix('masters/items')->name('masters.items.')->group(function () {
        Route::get('/', [ItemController::class, 'index'])->name('index');
        Route::get('/create', [ItemController::class, 'create'])->name('create');
        Route::post('/', [ItemController::class, 'store'])
            ->middleware('throttle:item-write')
            ->name('store');
        Route::post('/bulk', [ItemController::class, 'bulk'])
            ->middleware('throttle:item-bulk')
            ->name('bulk');
        Route::get('/preview-code', [ItemController::class, 'previewCode'])
            ->middleware('throttle:item-check')
            ->name('preview-code');
        Route::get('/check-name', [ItemController::class, 'checkName'])
            ->middleware('throttle:item-check')
            ->name('check-name');
        Route::get('/export', [ItemController::class, 'export'])
            ->middleware('throttle:item-export')
            ->name('export');
        Route::get('/import/template', [ItemController::class, 'importTemplate'])
            ->middleware('throttle:item-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemController::class, 'importPreview'])
            ->middleware('throttle:item-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemController::class, 'importConfirm'])
            ->middleware('throttle:item-import')
            ->name('import.confirm');
        Route::get('/{item}', [ItemController::class, 'show'])
            ->whereNumber('item')
            ->name('show');
        Route::get('/{item}/edit', [ItemController::class, 'edit'])
            ->whereNumber('item')
            ->name('edit');
        Route::match(['put', 'patch', 'post'], '/{item}', [ItemController::class, 'update'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('update');
        Route::delete('/{item}', [ItemController::class, 'destroy'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('destroy');
        Route::patch('/{item}/status', [ItemController::class, 'toggleStatus'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('toggle-status');
        Route::post('/{item}/attachments', [ItemController::class, 'storeAttachment'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('attachments.store');
        Route::get('/{item}/attachments/{attachment}/download', [ItemController::class, 'downloadAttachment'])
            ->whereNumber(['item', 'attachment'])
            ->name('attachments.download');
        Route::delete('/{item}/attachments/{attachment}', [ItemController::class, 'destroyAttachment'])
            ->whereNumber(['item', 'attachment'])
            ->middleware('throttle:item-write')
            ->name('attachments.destroy');
    });

    Route::prefix('api/items')->name('api.items.')->group(function () {
        Route::get('/', [ItemApiController::class, 'index'])->name('index');
        Route::post('/', [ItemApiController::class, 'store'])
            ->middleware('throttle:item-write')
            ->name('store');
        Route::post('/bulk', [ItemApiController::class, 'bulk'])
            ->middleware('throttle:item-bulk')
            ->name('bulk');
        Route::get('/options', [ItemApiController::class, 'options'])->name('options');
        Route::get('/export', [ItemApiController::class, 'export'])
            ->middleware('throttle:item-export')
            ->name('export');
        Route::get('/import/template', [ItemApiController::class, 'importTemplate'])
            ->middleware('throttle:item-export')
            ->name('import.template');
        Route::post('/import/preview', [ItemApiController::class, 'importPreview'])
            ->middleware('throttle:item-import')
            ->name('import.preview');
        Route::post('/import/confirm', [ItemApiController::class, 'importConfirm'])
            ->middleware('throttle:item-import')
            ->name('import.confirm');
        Route::get('/{item}', [ItemApiController::class, 'show'])
            ->whereNumber('item')
            ->name('show');
        Route::match(['put', 'patch'], '/{item}', [ItemApiController::class, 'update'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('update');
        Route::delete('/{item}', [ItemApiController::class, 'destroy'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('destroy');
        Route::patch('/{item}/status', [ItemApiController::class, 'toggleStatus'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('toggle-status');
        Route::get('/{item}/activity-logs', [ItemApiController::class, 'activityLogs'])
            ->whereNumber('item')
            ->name('activity-logs.index');
        Route::post('/{item}/attachments', [ItemApiController::class, 'storeAttachment'])
            ->whereNumber('item')
            ->middleware('throttle:item-write')
            ->name('attachments.store');
        Route::delete('/{item}/attachments/{attachment}', [ItemApiController::class, 'destroyAttachment'])
            ->whereNumber(['item', 'attachment'])
            ->middleware('throttle:item-write')
            ->name('attachments.destroy');
    });

    Route::prefix('masters/serial-numbers')->name('masters.serial-numbers.')->group(function () {
        Route::get('/', [SerialNumberController::class, 'index'])->name('index');
        Route::get('/create', [SerialNumberController::class, 'create'])->name('create');
        Route::post('/', [SerialNumberController::class, 'store'])
            ->middleware('throttle:serial-number-write')
            ->name('store');
        Route::post('/bulk', [SerialNumberController::class, 'bulk'])
            ->middleware('throttle:serial-number-bulk')
            ->name('bulk');
        Route::get('/check-serial', [SerialNumberController::class, 'checkSerial'])
            ->middleware('throttle:serial-number-check')
            ->name('check-serial');
        Route::get('/export', [SerialNumberController::class, 'export'])
            ->middleware('throttle:serial-number-export')
            ->name('export');
        Route::get('/{serialNumber}', [SerialNumberController::class, 'show'])
            ->whereNumber('serialNumber')
            ->name('show');
        Route::get('/{serialNumber}/edit', [SerialNumberController::class, 'edit'])
            ->whereNumber('serialNumber')
            ->name('edit');
        Route::match(['put', 'patch', 'post'], '/{serialNumber}', [SerialNumberController::class, 'update'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('update');
        Route::delete('/{serialNumber}', [SerialNumberController::class, 'destroy'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('destroy');
        Route::post('/{serialNumber}/transition', [SerialNumberController::class, 'transitionStatus'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('transition');
        Route::post('/{serialNumber}/attachments', [SerialNumberController::class, 'storeAttachment'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('attachments.store');
        Route::get('/{serialNumber}/attachments/{attachment}/download', [SerialNumberController::class, 'downloadAttachment'])
            ->whereNumber(['serialNumber', 'attachment'])
            ->name('attachments.download');
        Route::delete('/{serialNumber}/attachments/{attachment}', [SerialNumberController::class, 'destroyAttachment'])
            ->whereNumber(['serialNumber', 'attachment'])
            ->middleware('throttle:serial-number-write')
            ->name('attachments.destroy');
    });

    Route::prefix('api/serial-numbers')->name('api.serial-numbers.')->group(function () {
        Route::get('/', [SerialNumberApiController::class, 'index'])->name('index');
        Route::post('/', [SerialNumberApiController::class, 'store'])
            ->middleware('throttle:serial-number-write')
            ->name('store');
        Route::post('/bulk', [SerialNumberApiController::class, 'bulk'])
            ->middleware('throttle:serial-number-bulk')
            ->name('bulk');
        Route::get('/options', [SerialNumberApiController::class, 'options'])->name('options');
        Route::get('/export', [SerialNumberApiController::class, 'export'])
            ->middleware('throttle:serial-number-export')
            ->name('export');
        Route::get('/{serialNumber}', [SerialNumberApiController::class, 'show'])
            ->whereNumber('serialNumber')
            ->name('show');
        Route::match(['put', 'patch'], '/{serialNumber}', [SerialNumberApiController::class, 'update'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('update');
        Route::delete('/{serialNumber}', [SerialNumberApiController::class, 'destroy'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('destroy');
        Route::post('/{serialNumber}/transition', [SerialNumberApiController::class, 'transitionStatus'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('transition');
        Route::get('/{serialNumber}/status-histories', [SerialNumberApiController::class, 'statusHistory'])
            ->whereNumber('serialNumber')
            ->name('status-histories.index');
        Route::get('/{serialNumber}/activity-logs', [SerialNumberApiController::class, 'activityLogs'])
            ->whereNumber('serialNumber')
            ->name('activity-logs.index');
        Route::post('/{serialNumber}/attachments', [SerialNumberApiController::class, 'storeAttachment'])
            ->whereNumber('serialNumber')
            ->middleware('throttle:serial-number-write')
            ->name('attachments.store');
        Route::delete('/{serialNumber}/attachments/{attachment}', [SerialNumberApiController::class, 'destroyAttachment'])
            ->whereNumber(['serialNumber', 'attachment'])
            ->middleware('throttle:serial-number-write')
            ->name('attachments.destroy');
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
