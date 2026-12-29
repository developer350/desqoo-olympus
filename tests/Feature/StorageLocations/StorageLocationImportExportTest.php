<?php

use App\Enums\UserRole;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\UploadedFile;

test('admin can export storage locations and download import templates', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $wh = Warehouse::factory()->create(['warehouse_code' => 'WH-001', 'status' => 'active']);
    StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'location_code' => 'LOC-501',
        'location_name' => 'Exportable Zone',
    ]);

    $this->actingAs($admin)
        ->get('/masters/storage-locations/export?format=csv')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/storage-locations/export?format=xlsx')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/storage-locations/import/template?format=csv')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/storage-locations/import/template?format=xlsx')
        ->assertOk();
});

test('admin can preview and confirm csv import for storage locations', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    Warehouse::factory()->create(['warehouse_code' => 'WH-001', 'status' => 'active']);

    $csv = implode("\n", [
        'Location Code,Location Name,Warehouse Code,Location Type,Parent Location Code,Description,Zone Code,Aisle,Row,Area Name,Location Barcode,Allow Stock Receipt,Allow Stock Issue,Allow Stock Transfer,Allow Production Issue,Allow Finished Goods,Allow Mixed Items,Capacity Tracking,Maximum Capacity,Capacity Unit Code,Display Order,Remarks,Status',
        ',Imported Zone A,WH-001,Main Storage Area,,Auto code row,Z-A,A1,R1,Floor 1,BC-IMP-1,Yes,Yes,Yes,Yes,No,Yes,No,,,10,Valid row,active',
        ',Invalid Missing WH,WH-999,Main Storage Area,,,,,,,,Yes,Yes,Yes,No,No,Yes,No,,,20,Invalid WH,active',
    ]);

    $file = UploadedFile::fake()->createWithContent('locations.csv', $csv);

    $preview = $this->actingAs($admin)
        ->postJson('/masters/storage-locations/import/preview', ['file' => $file])
        ->assertOk()
        ->json();

    expect($preview['summary']['total'])->toBe(2);
    expect($preview['summary']['valid'])->toBe(1);
    expect($preview['summary']['invalid'])->toBe(1);

    $confirm = $this->actingAs($admin)
        ->postJson('/masters/storage-locations/import/confirm', ['token' => $preview['token']])
        ->assertOk()
        ->json();

    expect($confirm['imported'])->toBe(1);
    expect($confirm['skipped'])->toBe(1);
    expect(StorageLocation::query()->where('location_name', 'Imported Zone A')->exists())->toBeTrue();
});

test('csv import skips duplicate storage location names in same warehouse and parent', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $wh = Warehouse::factory()->create(['warehouse_code' => 'WH-001', 'status' => 'active']);
    StorageLocation::factory()->create([
        'warehouse_id' => $wh->id,
        'parent_location_id' => null,
        'location_code' => 'LOC-900',
        'location_name' => 'Existing Zone',
    ]);

    $csv = implode("\n", [
        'Location Code,Location Name,Warehouse Code,Location Type,Parent Location Code,Description,Zone Code,Aisle,Row,Area Name,Allow Stock Receipt,Allow Stock Issue,Allow Stock Transfer,Allow Production Issue,Allow Finished Goods,Allow Mixed Items,Capacity Tracking,Maximum Capacity,Capacity Unit Code,Display Order,Remarks,Status',
        ',Existing Zone,WH-001,Main Storage Area,,,Z-A,A1,R1,Floor 1,Yes,Yes,Yes,Yes,No,Yes,No,,,10,Duplicate of DB,active',
        ',Fresh Zone,WH-001,Main Storage Area,,,Z-B,A2,R2,Floor 1,Yes,Yes,Yes,Yes,No,Yes,No,,,20,Valid row,active',
        ',Fresh Zone,WH-001,Main Storage Area,,,Z-B,A2,R2,Floor 1,Yes,Yes,Yes,Yes,No,Yes,No,,,30,Duplicate in CSV,active',
    ]);

    $file = UploadedFile::fake()->createWithContent('locations_dup.csv', $csv);

    $preview = $this->actingAs($admin)
        ->postJson('/masters/storage-locations/import/preview', ['file' => $file])
        ->assertOk()
        ->json();

    expect($preview['summary']['total'])->toBe(3);
    expect($preview['summary']['valid'])->toBe(1);
    expect($preview['summary']['invalid'])->toBe(2);

    $confirm = $this->actingAs($admin)
        ->postJson('/masters/storage-locations/import/confirm', ['token' => $preview['token']])
        ->assertOk()
        ->json();

    expect($confirm['imported'])->toBe(1);
    expect($confirm['skipped'])->toBe(2);
    expect(StorageLocation::query()->where('location_name', 'Fresh Zone')->count())->toBe(1);
});
