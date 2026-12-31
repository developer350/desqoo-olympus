<?php

use App\Enums\UserRole;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\SerialNumber;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\ItemTypeSeeder;
use Database\Seeders\StockStatusSeeder;
use Database\Seeders\UnitSeeder;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(ItemCategorySeeder::class);
    $this->seed(StockStatusSeeder::class);
    $this->seed(ItemTypeSeeder::class);
});

it('allows authorized users to export serial numbers as xlsx and csv', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = Item::factory()->create([
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
        'status' => 'active',
    ]);
    SerialNumber::factory()->create(['item_id' => $item->id]);

    $this->actingAs($admin)
        ->get(route('masters.serial-numbers.export', ['format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.serial-numbers.export', ['format' => 'csv']))
        ->assertOk();
});
