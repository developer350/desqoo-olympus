<?php

use App\Enums\RackType;
use App\Enums\UserRole;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('racks api supports full crud, shelves, bins, status toggle, and activity logs', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id, 'status' => 'active']);

    $createRes = $this->actingAs($admin)
        ->postJson('/api/racks', [
            'warehouse_id' => $wh->id,
            'master_storage_location_id' => $loc->id,
            'rack_name' => 'API Rack 1',
            'rack_type' => RackType::Cantilever->value,
            'shelf_count' => 3,
            'bin_count' => 9,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rack_name', 'API Rack 1');

    $rackId = (int) $createRes->json('data.id');

    $this->actingAs($admin)
        ->getJson('/api/racks')
        ->assertOk()
        ->assertJsonPath('summary.total', 1);

    $this->actingAs($admin)
        ->getJson("/api/racks/{$rackId}")
        ->assertOk()
        ->assertJsonPath('data.id', $rackId);

    $this->actingAs($admin)
        ->postJson("/api/racks/{$rackId}/shelves", [
            'shelf_code' => 'S-01',
            'shelf_name' => 'Shelf 1',
            'level_number' => 1,
            'status' => 'active',
        ])
        ->assertCreated();

    $shelfId = (int) $this->actingAs($admin)
        ->getJson("/api/racks/{$rackId}/shelves")
        ->assertOk()
        ->json('data.0.id');

    $this->actingAs($admin)
        ->postJson("/api/racks/{$rackId}/bins", [
            'shelf_id' => $shelfId,
            'bin_code' => 'B-01',
            'bin_name' => 'Bin 1',
            'status' => 'active',
        ])
        ->assertCreated();

    $this->actingAs($admin)
        ->patchJson("/api/racks/{$rackId}/status", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    $this->actingAs($admin)
        ->getJson("/api/racks/{$rackId}/activity-logs")
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->actingAs($admin)
        ->deleteJson("/api/racks/{$rackId}")
        ->assertOk();

    expect(WarehouseRack::query()->find($rackId))->toBeNull();
});
