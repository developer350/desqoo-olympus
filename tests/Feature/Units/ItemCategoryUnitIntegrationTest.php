<?php

use App\Enums\UserRole;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

test('item category create and edit pages receive grouped unitOptions and validate active unit', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();
    $inactiveUnit = Unit::factory()->inactive()->derivedFrom($kg)->create();

    $this->actingAs($admin)
        ->get('/masters/item-categories/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/ItemCategories/Create')
            ->has('unitOptions', 26)
        );

    // Reject inactive unit on create
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Steel Plates',
            'default_unit_id' => $inactiveUnit->id,
        ])
        ->assertSessionHasErrors(['default_unit_id']);

    // Accept active unit on create
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Steel Plates',
            'default_unit_id' => $kg->id,
        ])
        ->assertRedirect('/masters/item-categories');

    $itemCat = ItemCategory::query()->where('category_name', 'Steel Plates')->firstOrFail();
    expect($itemCat->default_unit_id)->toBe($kg->id);
});

test('item category can retain existing inactive default unit on unrelated edit and exposes default_unit in api and show', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $unit = Unit::factory()->inactive()->create();
    $itemCat = ItemCategory::factory()->create([
        'category_name' => 'Legacy Material',
        'default_unit_id' => $unit->id,
    ]);

    // Edit page includes the retained inactive unit in unitOptions
    $this->actingAs($admin)
        ->get("/masters/item-categories/{$itemCat->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/ItemCategories/Edit')
            ->has('unitOptions', 1)
            ->where('unitOptions.0.id', $unit->id)
        );

    // Unrelated edit retaining existing inactive unit succeeds
    $this->actingAs($admin)
        ->put("/masters/item-categories/{$itemCat->id}", [
            'category_name' => 'Legacy Material Updated',
            'default_unit_id' => $unit->id,
        ])
        ->assertRedirect('/masters/item-categories');

    // API show exposes default_unit
    $this->actingAs($admin)
        ->getJson("/api/item-categories/{$itemCat->id}")
        ->assertOk()
        ->assertJsonPath('data.default_unit.id', $unit->id)
        ->assertJsonPath('data.default_unit.unit_symbol', $unit->unit_symbol);

    // Database FK restrictOnDelete prevents hard-deleting referenced unit
    expect(fn () => $unit->delete())->toThrow(QueryException::class);
});
