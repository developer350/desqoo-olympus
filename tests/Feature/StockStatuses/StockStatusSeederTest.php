<?php

use App\Models\StockStatus;
use Database\Seeders\StockStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds all 9 default stock statuses idempotently without duplicating on repeated runs', function () {
    $this->seed(StockStatusSeeder::class);
    expect(StockStatus::query()->count())->toBe(9);

    $expectedNames = [
        'Available',
        'Quality Inspection',
        'Quality Hold',
        'Rejected',
        'Damaged',
        'Quarantine',
        'Restricted',
        'Expired',
        'Scrap',
    ];

    foreach ($expectedNames as $name) {
        expect(StockStatus::query()->where('status_name', $name)->exists())->toBeTrue();
    }

    // Running seeder a second time must not create duplicates
    $this->seed(StockStatusSeeder::class);
    expect(StockStatus::query()->count())->toBe(9);
});

it('auto-generates codes safely even when STS-001 already exists', function () {
    StockStatus::factory()->create([
        'status_code' => 'STS-001',
        'status_name' => 'Custom Preexisting Status',
    ]);

    $this->seed(StockStatusSeeder::class);

    expect(StockStatus::query()->count())->toBe(10);
    expect(StockStatus::query()->where('status_name', 'Available')->first()?->status_code)
        ->toBe('STS-002');
});
