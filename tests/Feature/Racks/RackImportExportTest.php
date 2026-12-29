<?php

use App\Enums\UserRole;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('admin can export racks and download import templates', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['status' => 'active']);
    $loc = StorageLocation::factory()->create(['warehouse_id' => $wh->id, 'status' => 'active']);
    WarehouseRack::factory()->create([
        'warehouse_id' => $wh->id,
        'master_storage_location_id' => $loc->id,
    ]);

    $this->actingAs($admin)
        ->get('/masters/racks/export?format=xlsx')
        ->assertOk()
        ->assertHeader('content-disposition');

    $this->actingAs($admin)
        ->get('/masters/racks/export?format=csv')
        ->assertOk()
        ->assertHeader('content-disposition');

    $this->actingAs($admin)
        ->get('/masters/racks/import/template?format=csv')
        ->assertOk();
});

test('admin can preview and confirm csv import for racks', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $wh = Warehouse::factory()->create(['warehouse_code' => 'WH-IMP', 'status' => 'active']);
    $loc = StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'location_code' => 'LOC-IMP',
        'status' => 'active',
    ]);
    $unit = Unit::factory()->create(['unit_code' => 'KG', 'status' => 'active']);

    $csv = implode("\n", [
        'Rack Code,Rack Name,Warehouse Code,Storage Location Code,Rack Type,Description,Zone,Aisle,Row,Rack Number,Number of Shelves,Number of Bins,Capacity Tracking,Maximum Capacity,Capacity Unit Code,Max Weight Per Shelf,Display Order,Remarks,Status',
        ',Imported Rack 1,WH-IMP,LOC-IMP,Heavy Duty Rack,Desc 1,Z-A,A1,R1,RN-100,4,16,Yes,1000,KG,250,1,Remark 1,active',
        ',Invalid Cross Loc,WH-IMP,MISSING-LOC,Heavy Duty Rack,Desc 2,Z-A,A1,R2,RN-101,2,8,No,,,,2,,active',
    ]);

    $file = UploadedFile::fake()->createWithContent('racks.csv', $csv);

    $preview = $this->actingAs($admin)
        ->postJson('/masters/racks/import/preview', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('summary.total_rows', 2)
        ->assertJsonPath('summary.valid_rows', 1)
        ->assertJsonPath('summary.error_rows', 1);

    $token = (string) $preview->json('token');

    $this->actingAs($admin)
        ->postJson('/masters/racks/import/confirm', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('imported', 1);

    $rack = WarehouseRack::query()->where('rack_name', 'Imported Rack 1')->first();
    expect($rack)->not->toBeNull();
    expect($rack->master_storage_location_id)->toBe($loc->id);
    expect($rack->capacity_unit_id)->toBe($unit->id);
});
