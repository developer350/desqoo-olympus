<?php

use App\Enums\RackType;
use App\Enums\UserRole;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\WarehouseRackActivityLog;
use App\Models\WarehouseRackBin;
use App\Models\WarehouseRackShelf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to login from rack routes', function (): void {
    $this->get('/masters/racks')->assertRedirect('/login');
    $this->get('/masters/racks/create')->assertRedirect('/login');
    $this->post('/masters/racks', [])->assertRedirect('/login');
});

test('rbac matrix enforces rack permissions across all 6 roles', function (UserRole $role, bool $canView, bool $canCreate, bool $canDelete): void {
    $user = User::factory()->create(['role' => $role]);
    $wh = Warehouse::factory()->create();
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id]);
    $rack = WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
    ]);

    $this->actingAs($user)
        ->get('/masters/racks')
        ->assertStatus($canView ? 200 : 403);

    $this->actingAs($user)
        ->post('/masters/racks', [
            'warehouse_id' => $wh->id,
            'master_storage_location_id' => $loc->id,
            'rack_name' => 'RBAC Rack '.uniqid(),
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertStatus($canCreate ? 302 : 403);

    $this->actingAs($user)
        ->delete("/masters/racks/{$rack->id}")
        ->assertStatus($canDelete ? 302 : 403);
})->with([
    'super_admin' => [UserRole::SuperAdmin, true, true, true],
    'admin' => [UserRole::Admin, true, true, true],
    'production_manager' => [UserRole::ProductionManager, true, true, false],
    'supervisor' => [UserRole::Supervisor, true, false, false],
    'operator' => [UserRole::Operator, true, false, false],
    'viewer' => [UserRole::Viewer, true, false, false],
]);

test('admin can create, view, and edit rack with auto-generated code and activity history', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'status' => 'active',
        'zone_code' => 'Z-A',
        'aisle' => 'A1',
        'row' => 'R1',
    ]);
    $unit = Unit::factory()->create(['status' => 'active']);

    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh->id,
            'master_storage_location_id' => $loc->id,
            'rack_name' => 'Main Pallet Rack 1',
            'rack_type' => RackType::Pallet->value,
            'zone_code' => 'Z-A',
            'aisle' => 'A1',
            'row' => 'R1',
            'rack_number' => 'RN-01',
            'shelf_count' => 4,
            'bin_count' => 16,
            'capacity_tracking' => true,
            'maximum_capacity' => 1200,
            'capacity_unit_id' => $unit->id,
            'max_weight_per_shelf' => 300,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/racks');

    $rack = WarehouseRack::query()->where('rack_name', 'Main Pallet Rack 1')->firstOrFail();
    expect($rack->rack_code)->toStartWith('RCK-');
    expect($rack->rack_number)->toBe('RN-01');
    expect((bool) $rack->capacity_tracking)->toBeTrue();

    $this->actingAs($admin)
        ->get("/masters/racks/{$rack->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Racks/Show')
            ->where('rack.id', $rack->id)
            ->has('shelves', 0)
            ->has('bins', 0)
            ->has('storedItems', 0)
            ->has('activityLogs', 1)
        );

    $this->actingAs($admin)
        ->put("/masters/racks/{$rack->id}", [
            'warehouse_id' => $wh->id,
            'master_storage_location_id' => $loc->id,
            'rack_code' => $rack->rack_code,
            'rack_name' => 'Main Pallet Rack 1 Updated',
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 5,
            'bin_count' => 20,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertRedirect("/masters/racks/{$rack->id}");

    expect($rack->fresh()->rack_name)->toBe('Main Pallet Rack 1 Updated');
    expect(WarehouseRackActivityLog::query()->where('rack_id', $rack->id)->count())->toBe(2);
});

test('duplicate rack code, duplicate rack name in warehouse, and duplicate rack number in location are prevented', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh1 = Warehouse::factory()->create(['status' => 'active']);
    $wh2 = Warehouse::factory()->create(['status' => 'active']);
    $loc1 = StorageLocation::factory()->create(['warehouse_id' => $wh1->id, 'status' => 'active']);
    $loc2 = StorageLocation::factory()->create(['warehouse_id' => $wh1->id, 'status' => 'active']);

    WarehouseRack::factory()->create([
        'warehouse_id' => $wh1->id,
        'master_storage_location_id' => $loc1->id,
        'rack_code' => 'RCK-DUP',
        'rack_name' => 'Alpha Rack',
        'rack_number' => 'RN-10',
    ]);

    // Duplicate rack_code globally rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh2->id,
            'master_storage_location_id' => StorageLocation::factory()->create(['warehouse_id' => $wh2->id, 'status' => 'active'])->id,
            'rack_code' => 'RCK-DUP',
            'rack_name' => 'Beta Rack',
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('rack_code');

    // Duplicate rack_name in same warehouse rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $loc2->id,
            'rack_name' => '  alpha   rack  ',
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('rack_name');

    // Duplicate rack_number in same storage location rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $loc1->id,
            'rack_name' => 'Gamma Rack',
            'rack_number' => 'rn-10',
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('rack_number');

    // Same rack_number in different storage location is allowed
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $loc2->id,
            'rack_name' => 'Gamma Rack',
            'rack_number' => 'RN-10',
            'rack_type' => RackType::HeavyDuty->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/racks');
});

test('warehouse and storage location relationship and capacity validation are enforced', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh1 = Warehouse::factory()->create(['status' => 'active']);
    $wh2 = Warehouse::factory()->create(['status' => 'active']);
    $locWh1 = StorageLocation::factory()->create(['warehouse_id' => $wh1->id, 'status' => 'active']);
    $locWh2 = StorageLocation::factory()->create(['warehouse_id' => $wh2->id, 'status' => 'active']);
    $unit = Unit::factory()->create(['status' => 'active']);

    // Storage location from wh2 cannot be assigned when warehouse_id is wh1
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $locWh2->id,
            'rack_name' => 'Cross Warehouse Rack',
            'rack_type' => RackType::Bin->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => false,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('master_storage_location_id');

    // Capacity tracking enabled without maximum_capacity rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $locWh1->id,
            'rack_name' => 'Cap Rack 1',
            'rack_type' => RackType::Bin->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => true,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('maximum_capacity');

    // Maximum capacity entered without capacity_unit_id rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $locWh1->id,
            'rack_name' => 'Cap Rack 2',
            'rack_type' => RackType::Bin->value,
            'shelf_count' => 2,
            'bin_count' => 4,
            'capacity_tracking' => true,
            'maximum_capacity' => 500,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('capacity_unit_id');

    // Non-positive shelf/bin counts rejected
    $this->actingAs($admin)
        ->post('/masters/racks', [
            'warehouse_id' => $wh1->id,
            'master_storage_location_id' => $locWh1->id,
            'rack_name' => 'Zero Shelf Rack',
            'rack_type' => RackType::Bin->value,
            'shelf_count' => 0,
            'bin_count' => 0,
            'capacity_tracking' => true,
            'maximum_capacity' => 500,
            'capacity_unit_id' => $unit->id,
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['shelf_count', 'bin_count']);
});

test('shelf and bin management prevents duplicate identifiers and cross-rack assignments', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id, 'status' => 'active']);
    $rack1 = WarehouseRack::factory()->create(['warehouse_id' => $wh->id, 'master_storage_location_id' => $loc->id]);
    $rack2 = WarehouseRack::factory()->create(['warehouse_id' => $wh->id, 'master_storage_location_id' => $loc->id]);

    // Add shelf to rack1
    $this->actingAs($admin)
        ->post("/masters/racks/{$rack1->id}/shelves", [
            'shelf_code' => 'SH-01',
            'shelf_name' => 'Level 1',
            'level_number' => 1,
            'status' => 'active',
        ])
        ->assertRedirect();

    $shelf1 = WarehouseRackShelf::query()->where('rack_id', $rack1->id)->firstOrFail();

    // Duplicate shelf_code in rack1 rejected
    $this->actingAs($admin)
        ->post("/masters/racks/{$rack1->id}/shelves", [
            'shelf_code' => 'sh-01',
            'shelf_name' => 'Level 1 Dup',
            'level_number' => 2,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('shelf_code');

    // Add bin to rack1 linked to shelf1
    $this->actingAs($admin)
        ->post("/masters/racks/{$rack1->id}/bins", [
            'shelf_id' => $shelf1->id,
            'bin_code' => 'BIN-01',
            'bin_name' => 'Bin 01',
            'status' => 'active',
        ])
        ->assertRedirect();

    // Duplicate bin_code in rack1 rejected
    $this->actingAs($admin)
        ->post("/masters/racks/{$rack1->id}/bins", [
            'shelf_id' => $shelf1->id,
            'bin_code' => 'BIN-01',
            'bin_name' => 'Bin 01 Dup',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('bin_code');

    // Cross-rack shelf assignment on bin rejected
    $this->actingAs($admin)
        ->post("/masters/racks/{$rack2->id}/bins", [
            'shelf_id' => $shelf1->id,
            'bin_code' => 'BIN-01',
            'bin_name' => 'Bin 01',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('shelf_id');

    $bin1 = WarehouseRackBin::query()->where('rack_id', $rack1->id)->firstOrFail();

    // Cannot delete shelf with assigned bin
    $this->actingAs($admin)
        ->delete("/masters/racks/{$rack1->id}/shelves/{$shelf1->id}")
        ->assertSessionHasErrors('shelf');

    // Delete bin then shelf succeeds
    $this->actingAs($admin)
        ->delete("/masters/racks/{$rack1->id}/bins/{$bin1->id}")
        ->assertRedirect();

    $this->actingAs($admin)
        ->delete("/masters/racks/{$rack1->id}/shelves/{$shelf1->id}")
        ->assertRedirect();
});

test('deactivation excludes rack from put-away options and deletion is blocked when stock is linked', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id, 'status' => 'active']);

    $activeRack = WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
        'rack_code' => 'RCK-ACT',
        'status' => 'active',
    ]);
    $inactiveRack = WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
        'rack_code' => 'RCK-INACT',
        'status' => 'inactive',
    ]);

    // Options endpoint excludes inactive racks
    $this->actingAs($admin)
        ->getJson('/api/racks/options')
        ->assertOk()
        ->assertJsonFragment(['rack_code' => 'RCK-ACT'])
        ->assertJsonMissing(['rack_code' => 'RCK-INACT']);

    // Simulate linked stock_ledgers table
    Schema::create('stock_ledgers', function ($table): void {
        $table->id();
        $table->unsignedBigInteger('rack_id');
    });
    \Illuminate\Support\Facades\DB::table('stock_ledgers')->insert(['rack_id' => $activeRack->id]);

    $this->actingAs($admin)
        ->delete("/masters/racks/{$activeRack->id}")
        ->assertSessionHasErrors('rack');

    Schema::dropIfExists('stock_ledgers');

    // Deletion succeeds when no stock is linked
    $this->actingAs($admin)
        ->delete("/masters/racks/{$inactiveRack->id}")
        ->assertRedirect('/masters/racks');
});

test('search, filters, sorting, pagination, and bulk actions work on racks index', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id, 'status' => 'active']);

    $r1 = WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
        'rack_code' => 'RCK-901',
        'rack_name' => 'Alpha Heavy Rack',
        'rack_type' => RackType::HeavyDuty->value,
        'zone_code' => 'Z1',
        'status' => 'active',
    ]);
    $r2 = WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
        'rack_code' => 'RCK-902',
        'rack_name' => 'Beta Mobile Rack',
        'rack_type' => RackType::Mobile->value,
        'zone_code' => 'Z2',
        'status' => 'inactive',
    ]);

    $this->actingAs($admin)
        ->get('/masters/racks?search=Alpha&rack_type=heavy_duty&status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Racks/Index')
            ->has('racks.data', 1)
            ->where('racks.data.0.rack_code', 'RCK-901')
        );

    $this->actingAs($admin)
        ->post('/masters/racks/bulk', [
            'action' => 'activate',
            'ids' => [$r2->id],
        ])
        ->assertRedirect();

    expect($r2->fresh()->status)->toBe('active');
    expect($r1->fresh()->status)->toBe('active');
});
