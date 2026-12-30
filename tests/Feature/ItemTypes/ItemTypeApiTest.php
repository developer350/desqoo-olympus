<?php

use App\Enums\UserRole;
use App\Models\ItemType;
use App\Models\User;
use App\Services\ItemTypeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('supports full CRUD, selectable item options, and activity logs via API', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $createResponse = $this->actingAs($admin)
        ->postJson(route('api.item-types.store'), [
            'item_type_name' => 'API Finished Assembly',
            'status' => 'active',
            'maintain_stock' => true,
            'allow_purchase' => false,
            'allow_production' => true,
            'can_be_produced' => true,
            'can_be_dispatched' => true,
        ])
        ->assertCreated();

    $id = $createResponse->json('data.id');
    expect($createResponse->json('data.item_type_code'))->toBe('ITP-001');

    ItemType::factory()->inactive()->create([
        'item_type_name' => 'Inactive Type',
        'allow_production' => true,
        'can_be_produced' => true,
    ]);

    // Options endpoint excludes inactive item types
    $optionsResponse = $this->actingAs($admin)
        ->getJson(route('api.item-types.options', ['operation' => 'can_be_produced']))
        ->assertOk();

    $names = collect($optionsResponse->json('data'))->pluck('item_type_name')->all();
    expect($names)->toContain('API Finished Assembly')
        ->not->toContain('Inactive Type');

    // Activity logs endpoint
    $this->actingAs($admin)
        ->getJson(route('api.item-types.activity-logs.index', $id))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->patchJson(route('api.item-types.toggle-status', $id), ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    // Service assertUsableForItem rejects inactive type
    $service = app(ItemTypeService::class);
    $inactiveType = ItemType::query()->findOrFail($id);
    expect(fn () => $service->assertUsableForItem($inactiveType, 'production'))
        ->toThrow(ValidationException::class);

    $this->actingAs($admin)
        ->deleteJson(route('api.item-types.destroy', $id))
        ->assertOk();

    expect(ItemType::query()->whereKey($id)->exists())->toBeFalse();
});

it('enforces guest auth (401) and RBAC permissions across API endpoints', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $itemType = ItemType::factory()->create(['item_type_name' => 'API RBAC Type']);

    // Guest 401
    $this->getJson(route('api.item-types.index'))->assertUnauthorized();
    $this->getJson(route('api.item-types.show', $itemType))->assertUnauthorized();
    $this->postJson(route('api.item-types.store'), [])->assertUnauthorized();
    $this->putJson(route('api.item-types.update', $itemType), [])->assertUnauthorized();
    $this->deleteJson(route('api.item-types.destroy', $itemType))->assertUnauthorized();

    // Viewer can read index & show
    $this->actingAs($viewer)->getJson(route('api.item-types.index'))->assertOk();
    $this->actingAs($viewer)->getJson(route('api.item-types.show', $itemType))->assertOk();

    // Viewer forbidden on update, delete, toggle_status, bulk, import, export
    $this->actingAs($viewer)
        ->putJson(route('api.item-types.update', $itemType), [
            'item_type_name' => 'Blocked',
            'status' => 'active',
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->deleteJson(route('api.item-types.destroy', $itemType))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->patchJson(route('api.item-types.toggle-status', $itemType), ['status' => 'inactive'])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson(route('api.item-types.bulk'), [
            'action' => 'delete',
            'ids' => [$itemType->id],
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->getJson(route('api.item-types.export', ['format' => 'csv']))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->getJson(route('api.item-types.import.template', ['format' => 'csv']))
        ->assertForbidden();
});

it('supports API index, show, PUT/PATCH update, validation errors, and strict options filtering', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $negStock = ItemType::factory()->create([
        'item_type_code' => 'ITP-201',
        'item_type_name' => 'Negative Stock Type',
        'maintain_stock' => true,
        'allow_negative_stock' => true,
        'track_batch_lot' => false,
        'track_serial_number' => false,
    ]);
    $batchType = ItemType::factory()->create([
        'item_type_code' => 'ITP-202',
        'item_type_name' => 'Batch Tracked Type',
        'maintain_stock' => true,
        'track_batch_lot' => true,
    ]);
    $serialType = ItemType::factory()->create([
        'item_type_code' => 'ITP-203',
        'item_type_name' => 'Serial Tracked Type',
        'maintain_stock' => true,
        'track_serial_number' => true,
    ]);

    // GET index & show
    $this->actingAs($admin)
        ->getJson(route('api.item-types.index', ['search' => 'Batch']))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->getJson(route('api.item-types.show', $negStock))
        ->assertOk()
        ->assertJsonPath('data.item_type_code', 'ITP-201');

    // PUT & PATCH update
    $this->actingAs($admin)
        ->putJson(route('api.item-types.update', $negStock), [
            'item_type_code' => 'ITP-201',
            'item_type_name' => 'Negative Stock Updated',
            'status' => 'active',
            'maintain_stock' => true,
            'allow_negative_stock' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.item_type_name', 'Negative Stock Updated');

    $this->actingAs($admin)
        ->patchJson(route('api.item-types.update', $negStock), [
            'item_type_code' => 'ITP-201',
            'item_type_name' => 'Negative Stock Patched',
            'status' => 'active',
            'maintain_stock' => true,
            'allow_negative_stock' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.item_type_name', 'Negative Stock Patched');

    // Duplicate code (case-insensitive) & case/whitespace-insensitive name
    $this->actingAs($admin)
        ->postJson(route('api.item-types.store'), [
            'item_type_code' => 'itp-201',
            'item_type_name' => 'Another Type',
            'status' => 'active',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_type_code']);

    $this->actingAs($admin)
        ->postJson(route('api.item-types.store'), [
            'item_type_name' => '  negative   stock   patched ',
            'status' => 'active',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_type_name']);

    // Missing required fields, invalid status_color, invalid boolean
    $this->actingAs($admin)
        ->postJson(route('api.item-types.store'), [
            'status_color' => 'invalid-hex',
            'maintain_stock' => 'maybe',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['item_type_name', 'status', 'status_color', 'maintain_stock']);

    // Options filtering: negative_stock, batch_lot, serial_number, and invalid -> 422
    $negNames = collect(
        $this->actingAs($admin)
            ->getJson(route('api.item-types.options', ['operation' => 'negative_stock']))
            ->assertOk()
            ->json('data')
    )->pluck('item_type_code')->all();
    expect($negNames)->toBe(['ITP-201']);

    $batchNames = collect(
        $this->actingAs($admin)
            ->getJson(route('api.item-types.options', ['operation' => 'batch_lot']))
            ->assertOk()
            ->json('data')
    )->pluck('item_type_code')->all();
    expect($batchNames)->toBe(['ITP-202']);

    $serialNames = collect(
        $this->actingAs($admin)
            ->getJson(route('api.item-types.options', ['operation' => 'serial_number']))
            ->assertOk()
            ->json('data')
    )->pluck('item_type_code')->all();
    expect($serialNames)->toBe(['ITP-203']);

    $this->actingAs($admin)
        ->getJson(route('api.item-types.options', ['operation' => 'invalid']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['operation']);

    expect($batchType->id)->not->toBeNull();
    expect($serialType->id)->not->toBeNull();
});
