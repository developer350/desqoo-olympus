<?php

use App\Enums\UserRole;
use App\Models\ItemType;
use App\Models\ItemTypeActivityLog;
use App\Models\User;
use App\Services\ItemTypeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('renders item types index, create, show, and edit pages for authorized users and enforces permissions', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $itemType = ItemType::factory()->create(['item_type_name' => 'Custom Alloy']);

    $this->actingAs($viewer)
        ->get(route('masters.item-types.index'))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('masters.item-types.show', $itemType))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('masters.item-types.create'))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Blocked Type',
            'status' => 'active',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('masters.item-types.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.item-types.create'))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.item-types.edit', $itemType))
        ->assertOk();
});

it('auto-generates ITP-001 and rejects manual ITP- codes above 8 digits or >= 90000000', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Auto Generated Type',
            'status' => 'active',
            'maintain_stock' => true,
        ])
        ->assertRedirect(route('masters.item-types.index'));

    $created = ItemType::query()->where('item_type_name', 'Auto Generated Type')->first();
    expect($created?->item_type_code)->toBe('ITP-001');

    // Manual code >= 90000000 rejected
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_code' => 'ITP-90000000',
            'item_type_name' => 'Too High Suffix',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('item_type_code');

    // Manual code > 8 digits rejected
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_code' => 'ITP-123456789',
            'item_type_name' => 'Too Long Suffix',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('item_type_code');
});

it('enforces configuration dependency rules on create and partial update', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $service = app(ItemTypeService::class);

    // 1. maintain_stock = false with stock-dependent flag true -> rejected
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Service Item',
            'status' => 'active',
            'maintain_stock' => false,
            'allow_stock_issue' => true,
        ])
        ->assertSessionHasErrors('allow_stock_issue');

    // 2. can_be_produced = true without allow_production = true -> rejected
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Manufactured Part',
            'status' => 'active',
            'maintain_stock' => true,
            'allow_production' => false,
            'can_be_produced' => true,
        ])
        ->assertSessionHasErrors('can_be_produced');

    // 3. Scrap Material cannot enable production/BOM/dispatch
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Scrap Material',
            'status' => 'active',
            'maintain_stock' => true,
            'can_be_dispatched' => true,
        ])
        ->assertSessionHasErrors('can_be_dispatched');

    // 4. Finished Goods must have can_be_dispatched = true
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => 'Finished Goods',
            'status' => 'active',
            'maintain_stock' => true,
            'can_be_dispatched' => false,
        ])
        ->assertSessionHasErrors('can_be_dispatched');

    // Partial update merges with locked existing record before validating
    $type = $service->create([
        'item_type_name' => 'Partial Update Type',
        'maintain_stock' => true,
        'allow_stock_issue' => true,
        'allow_stock_transfer' => true,
        'allow_stock_adjustment' => true,
    ], $admin);

    expect(fn () => $service->update($type, ['maintain_stock' => false], $admin))
        ->toThrow(ValidationException::class);
});

it('records activity logs with field diffs, supports toggle, bulk actions, and blocks deletion when linked', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $service = app(ItemTypeService::class);

    $itemType = $service->create([
        'item_type_name' => 'Audited Type',
        'maintain_stock' => true,
        'allow_purchase' => true,
    ], $admin);

    $service->update($itemType, [
        'item_type_name' => 'Audited Type',
        'allow_purchase' => false,
        'remarks' => 'Updated remarks',
    ], $admin);

    $updateLog = ItemTypeActivityLog::query()
        ->where('item_type_id', $itemType->id)
        ->where('action', 'updated')
        ->first();

    expect($updateLog)->not->toBeNull();
    expect($updateLog?->metadata['changes']['allow_purchase'] ?? null)
        ->toBe(['from' => true, 'to' => false]);
    expect($updateLog?->metadata['changes']['remarks'] ?? null)
        ->toBe(['from' => null, 'to' => 'Updated remarks']);

    // Toggle status
    $this->actingAs($admin)
        ->patch(route('masters.item-types.toggle-status', $itemType), ['status' => 'inactive'])
        ->assertRedirect();
    expect($itemType->fresh()?->status)->toBe('inactive');

    // Check code/name availability
    $this->actingAs($admin)
        ->getJson(route('masters.item-types.check-code', ['code' => $itemType->item_type_code]))
        ->assertOk()
        ->assertJson(['available' => false]);

    $this->actingAs($admin)
        ->getJson(route('masters.item-types.check-name', ['name' => 'Brand New Name']))
        ->assertOk()
        ->assertJson(['available' => true]);

    // Simulate items table with a linked item -> blocks deletion
    Schema::create('items', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('item_type_id');
    });
    DB::table('items')->insert(['item_type_id' => $itemType->id]);

    $this->actingAs($admin)
        ->delete(route('masters.item-types.destroy', $itemType))
        ->assertSessionHasErrors('item_type');

    // Bulk activate & delete
    $deletable = $service->create(['item_type_name' => 'Deletable Type'], $admin);
    $this->actingAs($admin)
        ->post(route('masters.item-types.bulk'), [
            'action' => 'activate',
            'ids' => [$itemType->id],
        ])
        ->assertRedirect();
    expect($itemType->fresh()?->status)->toBe('active');

    $this->actingAs($admin)
        ->post(route('masters.item-types.bulk'), [
            'action' => 'delete',
            'ids' => [$itemType->id, $deletable->id],
        ])
        ->assertRedirect();

    expect(ItemType::query()->whereKey($itemType->id)->exists())->toBeTrue();
    expect(ItemType::query()->whereKey($deletable->id)->exists())->toBeFalse();
});

it('redirects guests to login on web item type endpoints', function () {
    $itemType = ItemType::factory()->create();

    $this->get(route('masters.item-types.index'))->assertRedirect(route('login'));
    $this->get(route('masters.item-types.create'))->assertRedirect(route('login'));
    $this->post(route('masters.item-types.store'), [])->assertRedirect(route('login'));
    $this->get(route('masters.item-types.show', $itemType))->assertRedirect(route('login'));
    $this->get(route('masters.item-types.edit', $itemType))->assertRedirect(route('login'));
    $this->put(route('masters.item-types.update', $itemType), [])->assertRedirect(route('login'));
    $this->patch(route('masters.item-types.toggle-status', $itemType), [])->assertRedirect(route('login'));
    $this->delete(route('masters.item-types.destroy', $itemType))->assertRedirect(route('login'));
});

it('supports web PUT/PATCH update and validates duplicates, required fields, and status_color', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $existing = ItemType::factory()->create([
        'item_type_code' => 'ITP-100',
        'item_type_name' => 'Copper Rod',
        'status' => 'active',
    ]);

    // PUT update
    $this->actingAs($admin)
        ->put(route('masters.item-types.update', $existing), [
            'item_type_code' => 'ITP-100',
            'item_type_name' => 'Copper Rod Updated',
            'status_color' => '#10B981',
            'display_order' => 15,
            'status' => 'active',
            'maintain_stock' => true,
        ])
        ->assertRedirect(route('masters.item-types.show', $existing));

    expect($existing->fresh()?->item_type_name)->toBe('Copper Rod Updated');

    // PATCH update
    $this->actingAs($admin)
        ->patch(route('masters.item-types.update', $existing), [
            'item_type_code' => 'ITP-100',
            'item_type_name' => 'Copper Rod Patched',
            'status_color' => '#3B82F6',
            'status' => 'active',
        ])
        ->assertRedirect(route('masters.item-types.show', $existing));

    expect($existing->fresh()?->item_type_name)->toBe('Copper Rod Patched');

    // Duplicate code (case-insensitive)
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_code' => 'itp-100',
            'item_type_name' => 'Unique Name',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('item_type_code');

    // Duplicate name (case & whitespace insensitive)
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'item_type_name' => '  copper   rod   patched ',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('item_type_name');

    // Missing required fields & invalid status_color
    $this->actingAs($admin)
        ->post(route('masters.item-types.store'), [
            'status_color' => 'red',
        ])
        ->assertSessionHasErrors(['item_type_name', 'status', 'status_color']);
});

it('enforces RBAC permission matrix across web item type actions', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $itemType = ItemType::factory()->create(['item_type_name' => 'Protected Type']);

    $this->actingAs($viewer)
        ->get(route('masters.item-types.edit', $itemType))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->put(route('masters.item-types.update', $itemType), [
            'item_type_name' => 'Hacked',
            'status' => 'active',
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->delete(route('masters.item-types.destroy', $itemType))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->patch(route('masters.item-types.toggle-status', $itemType), ['status' => 'inactive'])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('masters.item-types.bulk'), [
            'action' => 'delete',
            'ids' => [$itemType->id],
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('masters.item-types.bulk'), [
            'action' => 'activate',
            'ids' => [$itemType->id],
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->get(route('masters.item-types.export', ['format' => 'csv']))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->get(route('masters.item-types.import.template', ['format' => 'csv']))
        ->assertForbidden();
});
