<?php

use App\Enums\StorageLocationType;
use App\Enums\UserRole;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Inertia\Testing\AssertableInertia as Assert;

function makeUser(UserRole $role): User
{
    return User::factory()->create([
        'role' => $role,
        'is_active' => true,
    ]);
}

function makeWarehouse(string $code = 'WH-001', string $name = 'Main Warehouse', string $status = 'active'): Warehouse
{
    return Warehouse::factory()->create([
        'warehouse_code' => $code,
        'warehouse_name' => $name,
        'status' => $status,
    ]);
}

test('guests are redirected to login from storage location routes', function () {
    $this->get('/masters/storage-locations')->assertRedirect('/login');
    $this->get('/masters/storage-locations/create')->assertRedirect('/login');
    $this->post('/masters/storage-locations', [])->assertRedirect('/login');
});

test('rbac matrix enforces storage location permissions across all 6 roles', function (UserRole $role, bool $canCreate, bool $canUpdate, bool $canDelete, bool $canToggle) {
    $actor = makeUser($role);
    $warehouse = makeWarehouse();
    $location = StorageLocation::factory()->create([
        'warehouse_id' => $warehouse->id,
        'location_code' => 'LOC-100',
        'location_name' => 'Zone Alpha',
    ]);

    $this->actingAs($actor)
        ->get('/masters/storage-locations')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Masters/StorageLocations/Index'));

    $createResp = $this->actingAs($actor)
        ->post('/masters/storage-locations', [
            'location_name' => 'New Zone '.$role->value,
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ]);
    $canCreate ? $createResp->assertRedirect() : $createResp->assertForbidden();

    $updateResp = $this->actingAs($actor)
        ->put("/masters/storage-locations/{$location->id}", [
            'location_name' => 'Updated '.$role->value,
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ]);
    $canUpdate ? $updateResp->assertRedirect() : $updateResp->assertForbidden();

    $toggleResp = $this->actingAs($actor)
        ->patch("/masters/storage-locations/{$location->id}/status", ['status' => 'inactive']);
    $canToggle ? $toggleResp->assertRedirect() : $toggleResp->assertForbidden();

    $deleteResp = $this->actingAs($actor)
        ->delete("/masters/storage-locations/{$location->id}");
    $canDelete ? $deleteResp->assertRedirect() : $deleteResp->assertForbidden();
})->with([
    'super_admin' => [UserRole::SuperAdmin, true, true, true, true],
    'admin' => [UserRole::Admin, true, true, true, true],
    'production_manager' => [UserRole::ProductionManager, true, true, false, true],
    'supervisor' => [UserRole::Supervisor, false, false, false, false],
    'operator' => [UserRole::Operator, false, false, false, false],
    'viewer' => [UserRole::Viewer, false, false, false, false],
]);

test('admin can create, view, and edit storage location with auto-generated code, qr, and activity log', function () {
    $admin = makeUser(UserRole::Admin);
    $warehouse = makeWarehouse();
    $unit = Unit::factory()->create(['unit_code' => 'KG', 'unit_name' => 'Kilogram', 'unit_symbol' => 'kg', 'status' => 'active']);

    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Raw Material Bay 1',
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'zone_code' => 'Z-A',
            'aisle' => 'A1',
            'row' => 'R2',
            'area_name' => 'North Wing',
            'location_barcode' => 'BC-RAW-001',
            'allow_stock_receipt' => true,
            'allow_stock_issue' => true,
            'allow_stock_transfer' => true,
            'allow_production_issue' => true,
            'allow_finished_goods' => false,
            'allow_mixed_items' => true,
            'capacity_tracking' => true,
            'maximum_capacity' => 2500,
            'capacity_unit_id' => $unit->id,
            'display_order' => 5,
            'remarks' => 'Primary bay',
            'status' => 'active',
        ])
        ->assertRedirect('/masters/storage-locations');

    $location = StorageLocation::query()->where('location_name', 'Raw Material Bay 1')->firstOrFail();
    expect($location->location_code)->toBe('LOC-001');
    expect($location->qr_code)->toBe('DESQOO:LOC:LOC-001');
    expect($location->activityLogs()->count())->toBe(1);

    $this->actingAs($admin)
        ->get("/masters/storage-locations/{$location->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/StorageLocations/Show')
            ->where('storageLocation.location_code', 'LOC-001')
            ->where('capacityOverview.current_utilization', 0)
        );

    $this->actingAs($admin)
        ->put("/masters/storage-locations/{$location->id}", [
            'location_name' => 'Raw Material Bay 1 Updated',
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::StorageZone->value,
            'status' => 'active',
        ])
        ->assertRedirect("/masters/storage-locations/{$location->id}");

    expect($location->fresh()->location_name)->toBe('Raw Material Bay 1 Updated');
    expect($location->activityLogs()->count())->toBe(2);
});

test('duplicate location code, duplicate name in same warehouse and parent, and duplicate barcode are rejected', function () {
    $admin = makeUser(UserRole::Admin);
    $wh1 = makeWarehouse('WH-001', 'Warehouse One');
    $wh2 = makeWarehouse('WH-002', 'Warehouse Two');

    $existing = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'parent_location_id' => null,
        'location_code' => 'LOC-010',
        'location_name' => 'Bulk Zone',
        'location_barcode' => 'BC-UNIQUE-1',
    ]);

    // Duplicate code
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_code' => 'LOC-010',
            'location_name' => 'Another Zone',
            'warehouse_id' => $wh2->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('location_code');

    // Duplicate name in same warehouse & root parent (even with extra spaces/case)
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => '  bulk   zone ',
            'warehouse_id' => $wh1->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('location_name');

    // Same name IS allowed in different warehouse
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Bulk Zone',
            'warehouse_id' => $wh2->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/storage-locations');

    // Duplicate barcode rejected
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Different Name',
            'warehouse_id' => $wh1->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'location_barcode' => 'BC-UNIQUE-1',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('location_barcode');

    expect($existing->exists)->toBeTrue();
});

test('parent-child hierarchy validates same warehouse and prevents circular references', function () {
    $admin = makeUser(UserRole::Admin);
    $wh1 = makeWarehouse('WH-001', 'Warehouse One');
    $wh2 = makeWarehouse('WH-002', 'Warehouse Two');

    $parent = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'location_code' => 'LOC-201',
        'location_name' => 'Parent Zone',
    ]);
    $child = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'parent_location_id' => $parent->id,
        'location_code' => 'LOC-202',
        'location_name' => 'Child Bay',
    ]);
    $otherWhLoc = StorageLocation::factory()->create([
        'warehouse_id' => $wh2->id,
        'location_code' => 'LOC-203',
        'location_name' => 'Other WH Zone',
    ]);

    // Cross-warehouse parent rejected
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Invalid Cross WH Child',
            'warehouse_id' => $wh1->id,
            'parent_location_id' => $otherWhLoc->id,
            'location_type' => StorageLocationType::StorageZone->value,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('parent_location_id');

    // Self-parent rejected
    $this->actingAs($admin)
        ->put("/masters/storage-locations/{$parent->id}", [
            'location_name' => $parent->location_name,
            'warehouse_id' => $wh1->id,
            'parent_location_id' => $parent->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('parent_location_id');

    // Descendant as parent (circular) rejected
    $this->actingAs($admin)
        ->put("/masters/storage-locations/{$parent->id}", [
            'location_name' => $parent->location_name,
            'warehouse_id' => $wh1->id,
            'parent_location_id' => $child->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('parent_location_id');
});

test('capacity validation and location-type operation restrictions are enforced', function () {
    $admin = makeUser(UserRole::Admin);
    $warehouse = makeWarehouse();
    $inactiveUnit = Unit::factory()->create(['unit_code' => 'INACT', 'status' => 'inactive']);

    // Capacity tracking without unit/capacity fails
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Capacity Test',
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'capacity_tracking' => true,
            'maximum_capacity' => 0,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('maximum_capacity');

    // Inactive capacity unit rejected
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Capacity Unit Test',
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::MainStorageArea->value,
            'capacity_tracking' => true,
            'maximum_capacity' => 100,
            'capacity_unit_id' => $inactiveUnit->id,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('capacity_unit_id');

    // Quarantine area cannot allow stock issue, production issue, or finished goods
    $this->actingAs($admin)
        ->post('/masters/storage-locations', [
            'location_name' => 'Quarantine Bay',
            'warehouse_id' => $warehouse->id,
            'location_type' => StorageLocationType::QuarantineArea->value,
            'allow_stock_receipt' => true,
            'allow_stock_issue' => true,
            'allow_production_issue' => true,
            'allow_finished_goods' => true,
            'status' => 'active',
        ])
        ->assertSessionHasErrors([
            'allow_stock_issue',
            'allow_production_issue',
            'allow_finished_goods',
        ]);
});

test('inactive locations are excluded from transaction options and deletion is restricted when children or racks exist', function () {
    $admin = makeUser(UserRole::Admin);
    $wh1 = makeWarehouse('WH-001', 'Warehouse One');
    $wh2 = makeWarehouse('WH-002', 'Warehouse Two');

    $activeLoc = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'location_code' => 'LOC-301',
        'location_name' => 'Active Loc',
        'status' => 'active',
    ]);
    $inactiveLoc = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'location_code' => 'LOC-302',
        'location_name' => 'Inactive Loc',
        'status' => 'inactive',
    ]);
    $childLoc = StorageLocation::factory()->create([
        'warehouse_id' => $wh1->id,
        'parent_location_id' => $activeLoc->id,
        'location_code' => 'LOC-303',
        'location_name' => 'Child Loc',
        'status' => 'active',
    ]);

    // Options endpoint excludes inactive
    $this->actingAs($admin)
        ->getJson('/api/storage-locations/options')
        ->assertOk()
        ->assertJsonMissing(['location_code' => 'LOC-302'])
        ->assertJsonFragment(['location_code' => 'LOC-301']);

    // Cannot delete parent with child
    $this->actingAs($admin)
        ->delete("/masters/storage-locations/{$activeLoc->id}")
        ->assertSessionHasErrors('storage_location');

    // Rack warehouse validation
    $rackSameWh = WarehouseRack::query()->create([
        'warehouse_id' => $wh1->id,
        'rack_code' => 'RK-01',
        'rack_name' => 'Rack 01',
        'normalized_name' => 'rack 01',
        'rack_type' => 'rack',
        'status' => 'active',
    ]);
    $rackOtherWh = WarehouseRack::query()->create([
        'warehouse_id' => $wh2->id,
        'rack_code' => 'RK-02',
        'rack_name' => 'Rack 02',
        'normalized_name' => 'rack 02',
        'rack_type' => 'rack',
        'status' => 'active',
    ]);

    // Cross-warehouse rack rejected
    $this->actingAs($admin)
        ->post("/masters/storage-locations/{$childLoc->id}/racks", [
            'rack_id' => $rackOtherWh->id,
        ])
        ->assertSessionHasErrors('rack_id');

    // Same-warehouse rack succeeds and blocks deletion
    $this->actingAs($admin)
        ->post("/masters/storage-locations/{$childLoc->id}/racks", [
            'rack_id' => $rackSameWh->id,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->delete("/masters/storage-locations/{$childLoc->id}")
        ->assertSessionHasErrors('storage_location');

    // Unassign rack then delete child
    $this->actingAs($admin)
        ->delete("/masters/storage-locations/{$childLoc->id}/racks/{$rackSameWh->id}")
        ->assertRedirect();

    $this->actingAs($admin)
        ->delete("/masters/storage-locations/{$childLoc->id}")
        ->assertRedirect('/masters/storage-locations');

    expect(StorageLocation::query()->find($childLoc->id))->toBeNull();
});

test('search, filters, sorting, pagination, and bulk actions work on storage locations index', function () {
    $admin = makeUser(UserRole::Admin);
    $wh = makeWarehouse();

    $locA = StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'location_code' => 'LOC-401',
        'location_name' => 'Alpha Receiving',
        'location_type' => StorageLocationType::ReceivingArea->value,
        'zone_code' => 'Z-REC',
        'status' => 'active',
    ]);
    $locB = StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'location_code' => 'LOC-402',
        'location_name' => 'Beta Dispatch',
        'location_type' => StorageLocationType::DispatchArea->value,
        'zone_code' => 'Z-DSP',
        'status' => 'inactive',
    ]);

    $this->actingAs($admin)
        ->get('/masters/storage-locations?search=Alpha&status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('storageLocations.data', 1)
            ->where('storageLocations.data.0.location_code', 'LOC-401')
        );

    $this->actingAs($admin)
        ->post('/masters/storage-locations/bulk', [
            'action' => 'activate',
            'ids' => [$locB->id],
        ])
        ->assertRedirect();

    expect($locB->fresh()->status)->toBe('active');
    expect($locA->fresh()->status)->toBe('active');
});
