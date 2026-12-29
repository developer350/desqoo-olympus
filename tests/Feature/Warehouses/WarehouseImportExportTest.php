<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseActivityLog;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('admin can download warehouse templates and export xlsx and csv', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Warehouse::factory()->create([
        'warehouse_code' => 'WH-001',
        'warehouse_name' => 'Export Test Warehouse',
        'normalized_name' => 'export test warehouse',
    ]);

    $this->actingAs($admin)
        ->get('/masters/warehouses/import/template?format=xlsx')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/warehouses/import/template?format=csv')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/warehouses/export?format=xlsx')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/warehouses/export?format=csv')
        ->assertOk();
});

test('warehouse import preview validates rows and confirm creates warehouses with activity logs', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $writer = app(NativeSpreadsheetWriter::class);
    $path = $writer->writeXlsx(
        [
            'Warehouse Code',
            'Warehouse Name',
            'Warehouse Type',
            'City',
            'Allow Negative Stock',
            'Default Warehouse',
            'Status',
        ],
        [
            ['', 'Imported RM Store', 'Raw Material', 'Pune', 'No', 'Yes', 'active'],
            ['WH-900', 'Imported FG Store', 'Finished Goods', 'Mumbai', 'No', 'No', 'active'],
            ['WH-900', 'Duplicate Code Store', 'General', 'Delhi', 'No', 'No', 'active'],
        ],
        'Warehouses',
    );

    $file = new UploadedFile($path, 'warehouses.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $previewResponse = $this->actingAs($admin)
        ->postJson('/masters/warehouses/import/preview', ['file' => $file])
        ->assertOk();

    $preview = $previewResponse->json();
    expect($preview['total_rows'])->toBe(3);
    expect($preview['valid_count'])->toBe(2);
    expect($preview['invalid_count'])->toBe(1);

    $this->actingAs($admin)
        ->postJson('/masters/warehouses/import/confirm', [
            'import_token' => $preview['import_token'],
        ])
        ->assertOk()
        ->assertJson(['imported_count' => 2]);

    $rmStore = Warehouse::query()->where('warehouse_name', 'Imported RM Store')->first();
    $fgStore = Warehouse::query()->where('warehouse_name', 'Imported FG Store')->first();

    expect($rmStore)->not->toBeNull();
    expect($rmStore->warehouse_code)->toBe('WH-001');
    expect($rmStore->is_default)->toBeTrue();
    expect($fgStore)->not->toBeNull();
    expect($fgStore->warehouse_code)->toBe('WH-900');

    expect(WarehouseActivityLog::query()->where('warehouse_id', $rmStore->id)->where('action', 'imported')->exists())->toBeTrue();

    @unlink($path);
});
