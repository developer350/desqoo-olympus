<?php

use App\Enums\SerialLifecycleStatus;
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

it('returns 401 json for unauthenticated serial number api requests', function (): void {
    $this->getJson(route('api.serial-numbers.index'))->assertUnauthorized();
    $this->postJson(route('api.serial-numbers.store'), [])->assertUnauthorized();
});

it('supports api crud, selectable options filtering, and lifecycle transition', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = Item::factory()->create([
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
        'track_serial_number' => true,
        'status' => 'active',
    ]);

    $createRes = $this->actingAs($admin)->postJson(route('api.serial-numbers.store'), [
        'serial_number' => 'SN-API-001',
        'item_id' => $item->id,
        'lifecycle_status' => SerialLifecycleStatus::UnderInspection->value,
    ]);
    $createRes->assertCreated()->assertJsonPath('data.serial_number', 'SN-API-001');
    $serialId = (int) $createRes->json('data.id');

    // Transition to Available
    $this->actingAs($admin)->postJson(route('api.serial-numbers.transition', $serialId), [
        'lifecycle_status' => SerialLifecycleStatus::Available->value,
        'reason' => 'Approved',
    ])->assertOk()->assertJsonPath('data.lifecycle_status', 'available');

    // Non-available serial must NOT appear in selectable options
    $createdOnlySerial = SerialNumber::factory()->create([
        'serial_number' => 'SN-API-CREATED',
        'item_id' => $item->id,
        'lifecycle_status' => SerialLifecycleStatus::Created->value,
    ]);

    $optionsRes = $this->actingAs($admin)->getJson(route('api.serial-numbers.options'));
    $optionsRes->assertOk();
    $returnedIds = collect($optionsRes->json('data'))->pluck('id')->all();
    expect($returnedIds)->toContain($serialId);
    expect($returnedIds)->not->toContain($createdOnlySerial->id);

    $this->actingAs($admin)
        ->getJson(route('api.serial-numbers.status-histories.index', $serialId))
        ->assertOk();

    $this->actingAs($admin)
        ->getJson(route('api.serial-numbers.activity-logs.index', $serialId))
        ->assertOk();
});
