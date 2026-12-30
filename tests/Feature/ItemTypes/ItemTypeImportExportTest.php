<?php

use App\Enums\UserRole;
use App\Models\ItemType;
use App\Models\User;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

it('downloads import templates and exports item types in csv and xlsx formats', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    ItemType::factory()->create([
        'item_type_code' => 'ITP-001',
        'item_type_name' => 'Raw Material',
    ]);

    $this->actingAs($admin)
        ->get(route('masters.item-types.import.template', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.item-types.import.template', ['format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.item-types.export', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.item-types.export', ['format' => 'xlsx']))
        ->assertOk();
});

it('validates 20-column import rows, enforces config rules, skips invalid rows, and auto-generates blank codes', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    ItemType::factory()->create([
        'item_type_code' => 'ITP-001',
        'item_type_name' => 'Raw Material',
    ]);

    $headers = [
        'Item Type Code',
        'Item Type Name',
        'Description',
        'Status Color',
        'Display Order',
        'Maintain Stock',
        'Allow Purchase',
        'Allow Production',
        'Allow Stock Issue',
        'Allow Stock Transfer',
        'Allow Stock Adjustment',
        'Allow Negative Stock',
        'Track Batch / Lot',
        'Track Serial Number',
        'Can Be Used as BOM Component',
        'Can Be Produced',
        'Can Be Used in Production',
        'Can Be Dispatched',
        'Remarks',
        'Status',
    ];

    $rows = [
        // Row 2: Valid with blank code -> auto-generated ITP-002
        ['', 'Sub-Assembly', 'Manufactured sub-assembly', '#3B82F6', 20, 'Yes', 'No', 'Yes', 'Yes', 'Yes', 'Yes', 'No', 'Yes', 'No', 'Yes', 'Yes', 'Yes', 'No', '', 'active'],
        // Row 3: Invalid - duplicate name in DB
        ['ITP-099', 'Raw Material', '', '#10B981', 10, 'Yes', 'Yes', 'No', 'Yes', 'Yes', 'Yes', 'No', 'No', 'No', 'Yes', 'No', 'Yes', 'No', '', 'active'],
        // Row 4: Invalid - maintain_stock = No with allow_stock_issue = Yes
        ['ITP-100', 'Invalid Non-Stock', '', '#10B981', 10, 'No', 'Yes', 'No', 'Yes', 'No', 'No', 'No', 'No', 'No', 'No', 'No', 'No', 'No', '', 'active'],
        // Row 5: Invalid - missing name & invalid color
        ['ITP-101', '', '', 'not-hex', 10, 'Yes', 'Yes', 'No', 'Yes', 'Yes', 'Yes', 'No', 'No', 'No', 'No', 'No', 'No', 'No', '', 'active'],
    ];

    $path = app(NativeSpreadsheetWriter::class)->writeXlsx($headers, $rows, 'Import');
    $file = new UploadedFile($path, 'item-types.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $preview = $this->actingAs($admin)
        ->postJson(route('masters.item-types.import.preview'), ['file' => $file])
        ->assertOk();

    expect($preview->json('total_rows'))->toBe(4);
    expect($preview->json('valid_count'))->toBe(1);
    expect($preview->json('invalid_count'))->toBe(3);
    expect($preview->json('invalid_rows.0.row'))->toBe(3);
    expect($preview->json('invalid_rows.1.row'))->toBe(4);
    expect($preview->json('invalid_rows.2.row'))->toBe(5);

    $token = $preview->json('token');

    $this->actingAs($admin)
        ->postJson(route('masters.item-types.import.confirm'), ['token' => $token])
        ->assertOk()
        ->assertJsonPath('imported_count', 1);

    $imported = ItemType::query()->where('item_type_name', 'Sub-Assembly')->first();
    expect($imported)->not->toBeNull();
    expect($imported?->item_type_code)->toBe('ITP-002');
    expect(ItemType::query()->count())->toBe(2);
});

it('rejects invalid boolean values, invalid display_order, and oversized descriptions during import preview', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $headers = [
        'Item Type Code',
        'Item Type Name',
        'Description',
        'Status Color',
        'Display Order',
        'Maintain Stock',
        'Status',
    ];

    $rows = [
        ['ITP-301', 'Bad Boolean Row', 'Valid description', '#3B82F6', '10', 'maybe', 'active'],
        ['ITP-302', 'Bad Display Order Row', str_repeat('a', 2001), '#3B82F6', '10.5', 'Yes', 'active'],
    ];

    $path = app(NativeSpreadsheetWriter::class)->writeXlsx($headers, $rows, 'Import');
    $file = new UploadedFile($path, 'invalid-import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $preview = $this->actingAs($admin)
        ->postJson(route('masters.item-types.import.preview'), ['file' => $file])
        ->assertOk();

    expect($preview->json('valid_count'))->toBe(0);
    expect($preview->json('invalid_count'))->toBe(2);
    expect($preview->json('invalid_rows_truncated'))->toBeFalse();
    expect($preview->json('invalid_rows.0.error_summary'))->toContain('Maintain Stock');
    expect($preview->json('invalid_rows.1.error_summary'))->toContain('Description');
    expect($preview->json('invalid_rows.1.error_summary'))->toContain('Display Order');
});
