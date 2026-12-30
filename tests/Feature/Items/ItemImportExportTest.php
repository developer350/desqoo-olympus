<?php

use App\Enums\UserRole;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\Unit;
use App\Models\User;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\ItemTypeSeeder;
use Database\Seeders\StockStatusSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(ItemCategorySeeder::class);
    $this->seed(StockStatusSeeder::class);
    $this->seed(ItemTypeSeeder::class);
});

it('allows authorized users to download item templates and export xlsx and csv', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

    Item::factory()->create([
        'item_code' => 'RM-0001',
        'item_name' => 'MDF Board 18mm',
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->where('system_key', 'raw_material')->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
    ]);

    $this->actingAs($admin)
        ->get(route('masters.items.import.template', ['format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.items.import.template', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.items.export', ['format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.items.export', ['format' => 'csv']))
        ->assertOk();
});

it('validates csv/xlsx import preview and imports only valid rows with auto-generated codes', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $category = ItemCategory::query()->where('status', 'active')->firstOrFail();
    $rawType = ItemType::query()->where('system_key', 'raw_material')->firstOrFail();
    $uom = Unit::query()->where('status', 'active')->firstOrFail();

    $headers = [
        'Item Code',
        'Item Name',
        'Category Code',
        'Item Type Code',
        'Stock UOM Code',
        'Minimum Stock Level',
        'Status',
    ];

    $rows = [
        ['', 'Aluminium Profile 40x40', $category->category_code, $rawType->item_type_code, $uom->unit_code, '10', 'active'],
        ['', '', $category->category_code, $rawType->item_type_code, $uom->unit_code, '5', 'active'], // missing name
        ['', 'Bad Ref Item', 'NOPE-999', $rawType->item_type_code, $uom->unit_code, '-3', 'invalid_status'], // invalid cat, negative, invalid status
    ];

    $writer = app(NativeSpreadsheetWriter::class);
    $xlsxPath = $writer->writeXlsx($headers, $rows, 'Items');
    $upload = new UploadedFile($xlsxPath, 'items.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $previewRes = $this->actingAs($admin)
        ->postJson(route('masters.items.import.preview'), ['file' => $upload])
        ->assertOk();

    $data = $previewRes->json();
    expect($data['total_rows'])->toBe(3);
    expect($data['valid_count'])->toBe(1);
    expect($data['invalid_count'])->toBe(2);

    $this->actingAs($admin)
        ->postJson(route('masters.items.import.confirm'), ['token' => $data['token']])
        ->assertOk()
        ->assertJson(['imported_count' => 1]);

    $imported = Item::query()->where('item_name', 'Aluminium Profile 40x40')->firstOrFail();
    expect($imported->item_code)->toBe('RM-0001');
});
