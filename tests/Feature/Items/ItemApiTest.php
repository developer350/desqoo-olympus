<?php

use App\Enums\UserRole;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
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

it('returns 401 json for unauthenticated item api requests', function (): void {
    $this->getJson(route('api.items.index'))->assertUnauthorized();
    $this->postJson(route('api.items.store'), [])->assertUnauthorized();
});

it('supports api crud, active options filtering, status toggle, and activity logs', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $category = ItemCategory::query()->where('status', 'active')->firstOrFail();
    $rawType = ItemType::query()->where('system_key', 'raw_material')->firstOrFail();
    $uom = Unit::query()->where('status', 'active')->firstOrFail();

    $createRes = $this->actingAs($admin)->postJson(route('api.items.store'), [
        'item_name' => 'MS Square Pipe 25x25',
        'item_category_id' => $category->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $uom->id,
        'status' => 'active',
    ])->assertCreated();

    $id = $createRes->json('data.id');
    expect($createRes->json('data.item_code'))->toBe('RM-0001');

    $this->actingAs($admin)
        ->getJson(route('api.items.show', $id))
        ->assertOk()
        ->assertJsonPath('data.item_name', 'MS Square Pipe 25x25');

    $this->actingAs($admin)
        ->patchJson(route('api.items.toggle-status', $id), ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    // Inactive items are excluded from selectable transaction options
    $optionsRes = $this->actingAs($admin)->getJson(route('api.items.options'))->assertOk();
    expect($optionsRes->json('data'))->toHaveCount(0);

    $this->actingAs($admin)
        ->getJson(route('api.items.activity-logs.index', $id))
        ->assertOk();

    $this->actingAs($admin)
        ->deleteJson(route('api.items.destroy', $id))
        ->assertOk();

    expect(Item::query()->find($id))->toBeNull();
});
