<?php

use App\Enums\UserRole;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('authorized users can download templates and export xlsx and csv with formula neutralization', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);

    ItemCategory::factory()->create([
        'category_code' => 'CAT-001',
        'category_name' => '=CMD|calc',
        'default_item_type' => 'raw_material',
    ]);

    $this->actingAs($viewer)->get('/masters/item-categories/export')->assertForbidden();
    $this->actingAs($viewer)->get('/masters/item-categories/import/template')->assertForbidden();

    $this->actingAs($admin)
        ->get('/masters/item-categories/import/template?format=xlsx')
        ->assertOk();

    $this->actingAs($admin)
        ->get('/masters/item-categories/export?format=xlsx')
        ->assertOk();

    $csvResponse = $this->actingAs($admin)
        ->get('/masters/item-categories/export?format=csv')
        ->assertOk();

    $csvContent = file_get_contents($csvResponse->getFile()->getPathname());
    expect($csvContent)->toContain("'=CMD|calc");
});

test('import preview validates rows and confirm creates categories in topological order', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $pm = User::factory()->create(['role' => UserRole::ProductionManager]);

    ItemCategory::factory()->create([
        'category_code' => 'CAT-001',
        'category_name' => 'Existing Root',
    ]);

    $writer = app(NativeSpreadsheetWriter::class);
    $xlsxPath = $writer->writeXlsx(
        [
            'Category Code',
            'Category Name',
            'Parent Category Code',
            'Description',
            'Default Item Type',
            'Track Inventory',
            'Allow Batch Tracking',
            'Allow Serial Tracking',
            'Allow Variants',
            'Display Order',
            'Remarks',
            'Status',
        ],
        [
            // Child listed BEFORE parent in the same file -> topological sort must handle this!
            ['CAT-102', 'Batch Child', 'CAT-101', 'Child desc', 'component', 'Yes', 'No', 'No', 'No', 2, '', 'active'],
            ['CAT-101', 'Batch Parent', '', 'Parent desc', 'raw_material', 'Yes', 'No', 'No', 'No', 1, '', 'active'],
            // Invalid row (duplicate existing code)
            ['CAT-001', 'Duplicate Code Row', '', '', 'raw_material', 'Yes', 'No', 'No', 'No', 3, '', 'active'],
        ]
    );

    $upload = new UploadedFile($xlsxPath, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    // PM cannot import
    $this->actingAs($pm)
        ->postJson('/masters/item-categories/import/preview', ['file' => $upload])
        ->assertForbidden();

    $previewRes = $this->actingAs($admin)
        ->postJson('/masters/item-categories/import/preview', ['file' => $upload])
        ->assertOk()
        ->assertJsonPath('total_rows', 3)
        ->assertJsonPath('valid_count', 2)
        ->assertJsonPath('invalid_count', 1);

    $token = $previewRes->json('import_token');

    // Another user cannot confirm this token
    $otherAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
    $this->actingAs($otherAdmin)
        ->postJson('/masters/item-categories/import/confirm', ['import_token' => $token])
        ->assertUnprocessable();

    // Owner confirms
    $this->actingAs($admin)
        ->postJson('/masters/item-categories/import/confirm', ['import_token' => $token])
        ->assertOk()
        ->assertJsonPath('imported_count', 2)
        ->assertJsonPath('skipped_count', 1);

    $parent = ItemCategory::query()->where('category_code', 'CAT-101')->firstOrFail();
    $child = ItemCategory::query()->where('category_code', 'CAT-102')->firstOrFail();

    expect($child->parent_id)->toBe($parent->id);
    expect($child->category_level)->toBe(2);

    @unlink($xlsxPath);
});
