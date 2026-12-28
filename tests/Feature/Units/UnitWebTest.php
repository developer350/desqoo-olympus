<?php

use App\Enums\UserRole;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\UnitSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to login from units routes', function (): void {
    $this->get('/masters/units')->assertRedirect('/login');
    $this->get('/masters/units/create')->assertRedirect('/login');
});

test('rbac matrix enforces permissions across all 6 roles', function (UserRole $role, bool $canCreate, bool $canDelete, bool $canExport): void {
    $this->seed(UnitSeeder::class);
    $user = User::factory()->create(['role' => $role]);
    $base = Unit::query()->where('unit_code', 'UOM-001')->firstOrFail();

    $this->actingAs($user)
        ->get('/masters/units')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Masters/Units/Index'));

    $createResponse = $this->actingAs($user)->get('/masters/units/create');
    $canCreate ? $createResponse->assertOk() : $createResponse->assertForbidden();

    $storeResponse = $this->actingAs($user)->post('/masters/units', [
        'unit_name' => "Test Unit {$role->value}",
        'unit_symbol' => "t{$role->value}",
        'is_base_unit' => false,
        'base_unit_id' => $base->id,
        'conversion_factor' => '5',
    ]);
    $canCreate ? $storeResponse->assertRedirect() : $storeResponse->assertForbidden();

    $exportResponse = $this->actingAs($user)->get('/masters/units/export?format=csv');
    $canExport ? $exportResponse->assertOk() : $exportResponse->assertForbidden();

    $unit = Unit::factory()->derivedFrom($base)->create([
        'unit_name' => "Delete Unit {$role->value}",
        'unit_symbol' => "del{$role->value}",
    ]);
    $deleteResponse = $this->actingAs($user)->delete("/masters/units/{$unit->id}");
    $canDelete ? $deleteResponse->assertRedirect() : $deleteResponse->assertForbidden();
})->with([
    'super_admin' => [UserRole::SuperAdmin, true, true, true],
    'admin' => [UserRole::Admin, true, true, true],
    'production_manager' => [UserRole::ProductionManager, true, false, true],
    'supervisor' => [UserRole::Supervisor, false, false, true],
    'operator' => [UserRole::Operator, false, false, false],
    'viewer' => [UserRole::Viewer, false, false, false],
]);

test('admin can create and edit unit with auto-generated code and validations', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();

    $this->actingAs($admin)
        ->post('/masters/units', [
            'unit_name' => 'Quintal',
            'unit_symbol' => 'qtl',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '100',
            'allow_decimal_quantity' => true,
            'decimal_precision' => 2,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/units');

    $created = Unit::query()->where('unit_symbol', 'qtl')->firstOrFail();
    expect($created->unit_code)->toBe('UOM-027')
        ->and(bccomp((string) $created->conversion_factor, '100', 10))->toBe(0)
        ->and($created->decimal_precision)->toBe(2);

    // Duplicate name/symbol/code rejected
    $this->actingAs($admin)
        ->post('/masters/units', [
            'unit_code' => 'UOM-027',
            'unit_name' => 'quintal',
            'unit_symbol' => 'QTL',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '100',
        ])
        ->assertSessionHasErrors(['unit_code']);

    $this->actingAs($admin)
        ->post('/masters/units', [
            'unit_name' => 'quintal',
            'unit_symbol' => 'QTL',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '100',
        ])
        ->assertSessionHasErrors(['unit_name']);
});

test('search, filter, sort, and pagination work on units index', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->get('/masters/units?search=kg&unit_type=base&status=active&per_page=10')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Units/Index')
            ->has('units.data', 1)
            ->where('units.data.0.unit_code', 'UOM-006')
        );
});

test('base unit deactivation blocker and deletion restrictions are enforced', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();
    $gram = Unit::query()->where('unit_code', 'UOM-007')->firstOrFail();

    // Cannot deactivate base unit with active derived units
    $this->actingAs($admin)
        ->patch("/masters/units/{$kg->id}/status", ['status' => 'inactive'])
        ->assertSessionHasErrors(['status']);

    // Cannot delete base unit with derived units
    $this->actingAs($admin)
        ->delete("/masters/units/{$kg->id}")
        ->assertSessionHas('error');

    expect(Unit::query()->whereKey($kg->id)->exists())->toBeTrue();

    // Cannot delete unit linked to item_categories.default_unit_id
    ItemCategory::factory()->create(['default_unit_id' => $gram->id]);
    $this->actingAs($admin)
        ->delete("/masters/units/{$gram->id}")
        ->assertSessionHas('error');

    expect(Unit::query()->whereKey($gram->id)->exists())->toBeTrue();
});

test('bulk actions order non-base before base on deactivate and base before non-base on activate', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $base = Unit::factory()->create(['is_base_unit' => true]);
    $derived = Unit::factory()->derivedFrom($base)->create();

    $this->actingAs($admin)
        ->post('/masters/units/bulk', [
            'action' => 'deactivate',
            'ids' => [$base->id, $derived->id],
        ])
        ->assertSessionHas('success');

    expect($base->fresh()->status)->toBe('inactive')
        ->and($derived->fresh()->status)->toBe('inactive');

    $this->actingAs($admin)
        ->post('/masters/units/bulk', [
            'action' => 'activate',
            'ids' => [$derived->id, $base->id],
        ])
        ->assertSessionHas('success');

    expect($base->fresh()->status)->toBe('active')
        ->and($derived->fresh()->status)->toBe('active');
});

test('remarks persistence, show, edit, checkCode, sort, and decimal_precision clamping work', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();

    // Create with remarks and allow_decimal_quantity = false -> decimal_precision clamped to 0
    $this->actingAs($admin)
        ->post('/masters/units', [
            'unit_name' => 'Carat',
            'unit_symbol' => 'ct',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '0.0002',
            'allow_decimal_quantity' => false,
            'decimal_precision' => 5,
            'remarks' => 'Metric carat note',
        ])
        ->assertRedirect('/masters/units');

    $carat = Unit::query()->where('unit_symbol', 'ct')->firstOrFail();
    expect($carat->remarks)->toBe('Metric carat note')
        ->and($carat->decimal_precision)->toBe(0);

    // Update remarks and enable decimals
    $this->actingAs($admin)
        ->put("/masters/units/{$carat->id}", [
            'unit_name' => 'Metric Carat',
            'unit_symbol' => 'ct',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '0.0002',
            'allow_decimal_quantity' => true,
            'decimal_precision' => 3,
            'remarks' => 'Updated carat note',
        ])
        ->assertRedirect('/masters/units');

    expect($carat->fresh()->remarks)->toBe('Updated carat note')
        ->and($carat->fresh()->decimal_precision)->toBe(3);

    // Show & Edit pages
    $this->actingAs($admin)
        ->get("/masters/units/{$carat->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Units/Show')
            ->where('unit.remarks', 'Updated carat note')
        );

    $this->actingAs($admin)
        ->get("/masters/units/{$carat->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Units/Edit')
            ->where('unit.id', $carat->id)
        );

    // checkCode endpoint
    $this->actingAs($admin)
        ->getJson("/masters/units/check-code?code={$carat->unit_code}")
        ->assertOk()
        ->assertJsonPath('exists', true);

    $this->actingAs($admin)
        ->getJson("/masters/units/check-code?code={$carat->unit_code}&ignore_id={$carat->id}")
        ->assertOk()
        ->assertJsonPath('exists', false);

    // Sort descending by unit_name
    $this->actingAs($admin)
        ->get('/masters/units?sort=unit_name&direction=desc&per_page=10')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Units/Index')
            ->where('filters.sort', 'unit_name')
            ->where('filters.direction', 'desc')
        );
});
