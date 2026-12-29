<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseActivityLog;
use App\Models\WarehouseRack;
use App\Models\WarehouseStorageLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('warehouse detail page renders with all 6 tabs data', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $warehouse = Warehouse::factory()->create([
        'track_storage_locations' => true,
        'track_rack_shelf_bin' => true,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get("/masters/warehouses/{$warehouse->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Warehouses/Show')
            ->where('warehouse.id', $warehouse->id)
            ->has('storageLocations', 0)
            ->has('racks', 0)
            ->has('stockOverview', 0)
            ->has('stockMovements', 0)
            ->has('activityLogs')
        );
});

test('storage locations and racks validate warehouse relationships and log activity', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $whA = Warehouse::factory()->create(['track_storage_locations' => true, 'track_rack_shelf_bin' => true]);
    $whB = Warehouse::factory()->create(['track_storage_locations' => true, 'track_rack_shelf_bin' => true]);

    // Create storage location in whA
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whA->id}/storage-locations", [
            'location_code' => 'ZONE-A',
            'location_name' => 'Zone A',
            'location_type' => 'zone',
            'status' => 'active',
        ])
        ->assertRedirect();

    $locA = WarehouseStorageLocation::query()->where('warehouse_id', $whA->id)->firstOrFail();

    // Create inactive storage location in whA
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whA->id}/storage-locations", [
            'location_code' => 'ZONE-INACT',
            'location_name' => 'Zone Inactive',
            'location_type' => 'zone',
            'status' => 'inactive',
        ])
        ->assertRedirect();

    $locInactive = WarehouseStorageLocation::query()
        ->where('warehouse_id', $whA->id)
        ->where('location_code', 'ZONE-INACT')
        ->firstOrFail();

    // Duplicate code in same warehouse rejected
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whA->id}/storage-locations", [
            'location_code' => 'ZONE-A',
            'location_name' => 'Zone A2',
            'location_type' => 'zone',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('location_code');

    // Same code in whB is allowed
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whB->id}/storage-locations", [
            'location_code' => 'ZONE-A',
            'location_name' => 'Zone A',
            'location_type' => 'zone',
            'status' => 'active',
        ])
        ->assertRedirect();

    // Assigning whA's storage location to a rack in whB is rejected
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whB->id}/racks", [
            'storage_location_id' => $locA->id,
            'rack_code' => 'RACK-01',
            'rack_name' => 'Rack 01',
            'rack_type' => 'rack',
            'shelf_count' => 4,
            'bin_count' => 16,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('storage_location_id');

    // Assigning inactive storage location to rack in whA is rejected
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whA->id}/racks", [
            'storage_location_id' => $locInactive->id,
            'rack_code' => 'RACK-02',
            'rack_name' => 'Rack 02',
            'rack_type' => 'rack',
            'shelf_count' => 4,
            'bin_count' => 16,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('storage_location_id');

    // Valid rack in whA linked to locA succeeds
    $this->actingAs($admin)
        ->post("/masters/warehouses/{$whA->id}/racks", [
            'storage_location_id' => $locA->id,
            'rack_code' => 'RACK-01',
            'rack_name' => 'Rack 01',
            'rack_type' => 'rack',
            'aisle' => 'A1',
            'shelf_count' => 4,
            'bin_count' => 16,
            'status' => 'active',
        ])
        ->assertRedirect();

    $rack = WarehouseRack::query()->where('warehouse_id', $whA->id)->firstOrFail();

    // Cannot delete locA while rack is assigned
    $this->actingAs($admin)
        ->delete("/masters/warehouses/{$whA->id}/storage-locations/{$locA->id}")
        ->assertSessionHas('error');

    // Delete rack then delete locA succeeds
    $this->actingAs($admin)
        ->delete("/masters/warehouses/{$whA->id}/racks/{$rack->id}")
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->delete("/masters/warehouses/{$whA->id}/storage-locations/{$locA->id}")
        ->assertSessionHas('success');

    expect(WarehouseActivityLog::query()->where('warehouse_id', $whA->id)->count())->toBeGreaterThanOrEqual(4);
});
