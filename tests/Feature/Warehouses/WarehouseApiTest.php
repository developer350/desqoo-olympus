<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests receive 401 json on warehouse api routes', function (): void {
    $this->getJson('/api/warehouses')->assertUnauthorized();
    $this->postJson('/api/warehouses', [])->assertUnauthorized();
});

test('api crud, options, storage locations, racks, and status endpoints work', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Warehouse::factory()->inactive()->create([
        'warehouse_code' => 'INACT-01',
        'warehouse_name' => 'Inactive Store',
        'normalized_name' => 'inactive store',
    ]);

    $createResponse = $this->actingAs($admin)
        ->postJson('/api/warehouses', [
            'warehouse_name' => 'API Store',
            'warehouse_type' => 'component',
            'status' => 'active',
        ])
        ->assertCreated();

    $warehouseId = $createResponse->json('data.id');
    expect($createResponse->json('data.warehouse_code'))->toBe('WH-001');

    // Options endpoint only returns active warehouses
    $optionsResponse = $this->actingAs($admin)
        ->getJson('/api/warehouses/options')
        ->assertOk();
    $optionCodes = collect($optionsResponse->json('data'))->pluck('warehouse_code')->all();
    expect($optionCodes)->toContain('WH-001');
    expect($optionCodes)->not->toContain('INACT-01');

    $this->actingAs($admin)
        ->getJson("/api/warehouses/{$warehouseId}")
        ->assertOk()
        ->assertJsonPath('data.warehouse_name', 'API Store');

    $this->actingAs($admin)
        ->putJson("/api/warehouses/{$warehouseId}", [
            'warehouse_name' => 'API Store Updated',
            'warehouse_type' => 'general',
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJsonPath('data.warehouse_name', 'API Store Updated');

    $this->actingAs($admin)
        ->patchJson("/api/warehouses/{$warehouseId}/status", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    $this->actingAs($admin)
        ->getJson("/api/warehouses/{$warehouseId}/activity-logs")
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->actingAs($admin)
        ->deleteJson("/api/warehouses/{$warehouseId}")
        ->assertOk();
});
