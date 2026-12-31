<?php

namespace App\Providers;

use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\StorageLocation;
use App\Models\StockStatus;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Policies\ItemCategoryPolicy;
use App\Policies\ItemPolicy;
use App\Policies\SerialNumberPolicy;
use App\Policies\ItemTypePolicy;
use App\Policies\RackPolicy;
use App\Policies\StorageLocationPolicy;
use App\Policies\StockStatusPolicy;
use App\Policies\UnitCategoryPolicy;
use App\Policies\UnitPolicy;
use App\Policies\UserPolicy;
use App\Policies\WarehousePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(ItemCategory::class, ItemCategoryPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(UnitCategory::class, UnitCategoryPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(StorageLocation::class, StorageLocationPolicy::class);
        Gate::policy(WarehouseRack::class, RackPolicy::class);
        Gate::policy(StockStatus::class, StockStatusPolicy::class);
        Gate::policy(ItemType::class, ItemTypePolicy::class);
        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(SerialNumber::class, SerialNumberPolicy::class);

        RateLimiter::for('serial-number-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('serial-number-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('serial-number-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('serial-number-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('item-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('item-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('item-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('item-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('item-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('item-type-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('item-type-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('item-type-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('item-type-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('item-type-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('stock-status-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('stock-status-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('stock-status-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('stock-status-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('stock-status-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('rack-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('rack-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('rack-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('rack-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('rack-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('storage-location-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('storage-location-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('storage-location-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('storage-location-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('storage-location-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('warehouse-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('warehouse-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('warehouse-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('warehouse-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('warehouse-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('unit-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('unit-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('unit-convert', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('unit-bulk', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('unit-check', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('unit-write', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('item-category-import', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('item-category-export', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('admin-reset-link', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('admin-bulk-users', function (Request $request) {
            $key = $request->user() !== null
                ? 'user:'.$request->user()->id
                : 'ip:'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        Password::defaults(function () {
            return Password::min(8)->mixedCase()->numbers();
        });

        // 30 days (43,200 minutes) for "Remember me" sessions.
        Auth::guard('web')->setRememberDuration(43200);

        if ($this->app->isProduction()) {
            $appUrl = (string) config('app.url');

            if ($appUrl !== '') {
                URL::forceRootUrl($appUrl);
            }

            URL::forceScheme('https');
        }
    }
}
