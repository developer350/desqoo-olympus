<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $email = Str::lower(trim((string) env('SEED_ADMIN_EMAIL', 'admin@desqoosparta.local')));
        $password = (string) env('SEED_ADMIN_PASSWORD', 'password@1234');

        $admin = User::withTrashed()->firstOrNew(['email' => $email]);
        $admin->forceFill([
            'name' => 'Desqoo Sparta Administrator',
            'password' => $password,
            'email_verified_at' => now(),
            
            'role' => UserRole::SuperAdmin,
            'is_active' => true,
            'is_system' => true,
            'deleted_at' => null,
        ])->save();

        $this->call([
            UnitSeeder::class,
            ItemCategorySeeder::class,
            StockStatusSeeder::class,
            ItemTypeSeeder::class,
            ItemSeeder::class,
        ]);
    }
}
