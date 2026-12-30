<?php

use App\Enums\UserRole;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\StockStatus;
use App\Models\StorageLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Database\Seeders\ItemCategorySeeder;
use Database\Seeders\ItemTypeSeeder;
use Database\Seeders\StockStatusSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(ItemCategorySeeder::class);
    $this->seed(StockStatusSeeder::class);
    $this->seed(ItemTypeSeeder::class);
});

it('redirects guests from item master web routes', function (): void {
    $this->get(route('masters.items.index'))->assertRedirect(route('login'));
    $this->get(route('masters.items.create'))->assertRedirect(route('login'));
    $this->post(route('masters.items.store'), [])->assertRedirect(route('login'));
});

it('enforces rbac permissions across all 6 roles', function (UserRole $role, bool $canCreate, bool $canDelete): void {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)->get(route('masters.items.index'))->assertOk();

    if ($canCreate) {
        $this->actingAs($user)->get(route('masters.items.create'))->assertOk();
    } else {
        $this->actingAs($user)->get(route('masters.items.create'))->assertForbidden();
        $this->actingAs($user)->post(route('masters.items.store'), [])->assertForbidden();
    }

    $item = Item::factory()->create([
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
    ]);

    if ($canDelete) {
        $this->actingAs($user)->delete(route('masters.items.destroy', $item))->assertRedirect();
    } else {
        $this->actingAs($user)->delete(route('masters.items.destroy', $item))->assertForbidden();
    }
})->with([
    'super_admin' => [UserRole::SuperAdmin, true, true],
    'admin' => [UserRole::Admin, true, true],
    'production_manager' => [UserRole::ProductionManager, true, false],
    'supervisor' => [UserRole::Supervisor, false, false],
    'operator' => [UserRole::Operator, false, false],
    'viewer' => [UserRole::Viewer, false, false],
]);

it('auto-generates item codes by item type prefix and preserves code when name is edited', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $category = ItemCategory::query()->where('status', 'active')->firstOrFail();
    $uom = Unit::query()->where('status', 'active')->firstOrFail();

    $prefixes = [
        'raw_material' => 'RM-0001',
        'component' => 'CMP-0001',
        'consumable' => 'CON-0001',
        'semi_finished' => 'SFG-0001',
        'finished_good' => 'FG-0001',
        'spare_part' => 'SP-0001',
        'packing_material' => 'PM-0001',
        'scrap' => 'SCM-0001',
    ];

    foreach ($prefixes as $systemKey => $expectedCode) {
        $type = ItemType::query()->where('system_key', $systemKey)->firstOrFail();

        $this->actingAs($admin)->post(route('masters.items.store'), [
            'item_name' => "Test {$systemKey} Item",
            'item_category_id' => $category->id,
            'item_type_id' => $type->id,
            'stock_uom_id' => $uom->id,
            'maintain_stock' => $type->maintain_stock,
            'allow_purchase' => $type->allow_purchase,
            'allow_stock_issue' => $type->allow_stock_issue,
            'allow_stock_transfer' => $type->allow_stock_transfer,
            'allow_stock_adjustment' => $type->allow_stock_adjustment,
            'allow_negative_stock' => $type->allow_negative_stock,
            'track_batch_lot' => $type->track_batch_lot,
            'track_serial_number' => $type->track_serial_number,
            'can_be_produced' => $type->can_be_produced,
            'can_be_used_in_production' => $type->can_be_used_in_production,
            'production_issue_allowed' => $type->can_be_used_in_production && $type->allow_stock_issue,
            'status' => 'active',
        ])->assertRedirect();

        $created = Item::query()->where('item_name', "Test {$systemKey} Item")->firstOrFail();
        expect($created->item_code)->toBe($expectedCode);
    }

    // Edit name on RM-0001 and verify item_code does NOT change
    $rmItem = Item::query()->where('item_code', 'RM-0001')->firstOrFail();
    $this->actingAs($admin)->put(route('masters.items.update', $rmItem), [
        'item_name' => 'Renamed MDF Board 18mm',
        'item_category_id' => $category->id,
        'item_type_id' => $rmItem->item_type_id,
        'stock_uom_id' => $uom->id,
        'maintain_stock' => true,
        'allow_purchase' => true,
        'allow_stock_issue' => true,
        'allow_stock_transfer' => true,
        'allow_stock_adjustment' => true,
        'allow_negative_stock' => false,
        'track_batch_lot' => true,
        'track_serial_number' => false,
        'can_be_produced' => false,
        'can_be_used_in_production' => true,
        'production_issue_allowed' => true,
        'status' => 'active',
    ])->assertRedirect();

    expect($rmItem->fresh()->item_code)->toBe('RM-0001');
    expect($rmItem->fresh()->item_name)->toBe('Renamed MDF Board 18mm');
});

it('validates duplicate names, inactive references, hierarchy, stock levels, and item type restrictions', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $activeCat = ItemCategory::query()->where('status', 'active')->firstOrFail();
    $inactiveCat = ItemCategory::factory()->create(['status' => 'inactive']);
    $rawType = ItemType::query()->where('system_key', 'raw_material')->firstOrFail();
    $inactiveType = ItemType::factory()->create(['status' => 'inactive']);
    $activeUom = Unit::query()->where('status', 'active')->firstOrFail();
    $inactiveUom = Unit::factory()->create(['status' => 'inactive']);
    $inactiveStatus = StockStatus::factory()->create(['status' => 'inactive']);

    $wh1 = Warehouse::factory()->create(['status' => 'active']);
    $wh2 = Warehouse::factory()->create(['status' => 'active']);
    $locOtherWh = StorageLocation::factory()->create(['warehouse_id' => $wh2->id, 'status' => 'active']);
    $rackOtherWh = WarehouseRack::factory()->create(['warehouse_id' => $wh2->id, 'status' => 'active']);

    // Missing item name
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => '',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'status' => 'active',
    ])->assertSessionHasErrors('item_name');

    // Inactive category
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $inactiveCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'status' => 'active',
    ])->assertSessionHasErrors('item_category_id');

    // Inactive item type
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $inactiveType->id,
        'stock_uom_id' => $activeUom->id,
        'status' => 'active',
    ])->assertSessionHasErrors('item_type_id');

    // Inactive UOM
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $inactiveUom->id,
        'status' => 'active',
    ])->assertSessionHasErrors('stock_uom_id');

    // Inactive stock status
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'default_stock_status_id' => $inactiveStatus->id,
        'status' => 'active',
    ])->assertSessionHasErrors('default_stock_status_id');

    // Storage location belonging to different warehouse
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'default_warehouse_id' => $wh1->id,
        'default_storage_location_id' => $locOtherWh->id,
        'status' => 'active',
    ])->assertSessionHasErrors('default_storage_location_id');

    // Rack belonging to different warehouse
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'default_warehouse_id' => $wh1->id,
        'default_rack_id' => $rackOtherWh->id,
        'status' => 'active',
    ])->assertSessionHasErrors('default_rack_id');

    // Reorder level > max stock level
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'maximum_stock_level' => 100,
        'reorder_level' => 150,
        'status' => 'active',
    ])->assertSessionHasErrors('reorder_level');

    // Negative stock control
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'minimum_stock_level' => -5,
        'status' => 'active',
    ])->assertSessionHasErrors('minimum_stock_level');

    // Item Type restriction: Raw Material cannot be produced
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'Valid Name',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'can_be_produced' => true,
        'status' => 'active',
    ])->assertSessionHasErrors('can_be_produced');

    // Create item and test duplicate name
    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'MDF Board 18mm',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'status' => 'active',
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => '  mdf   board  18mm ',
        'item_category_id' => $activeCat->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $activeUom->id,
        'status' => 'active',
    ])->assertSessionHasErrors('item_name');
});

it('supports image upload, attachments upload/download/delete, status toggle, and activity logs', function (): void {
    Storage::fake('public');
    Storage::fake('local');

    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $category = ItemCategory::query()->where('status', 'active')->firstOrFail();
    $rawType = ItemType::query()->where('system_key', 'raw_material')->firstOrFail();
    $uom = Unit::query()->where('status', 'active')->firstOrFail();

    $image = UploadedFile::fake()->image('mdf.png', 200, 200);

    $this->actingAs($admin)->post(route('masters.items.store'), [
        'item_name' => 'MDF Board 18mm',
        'item_category_id' => $category->id,
        'item_type_id' => $rawType->id,
        'stock_uom_id' => $uom->id,
        'hsn_code' => '44111400',
        'item_image' => $image,
        'status' => 'active',
    ])->assertRedirect();

    $item = Item::query()->where('item_name', 'MDF Board 18mm')->firstOrFail();
    expect($item->hsn_code)->toBe('44111400');
    expect($item->item_image)->not->toBeNull();
    Storage::disk('public')->assertExists($item->item_image);

    // Upload attachment
    $doc = UploadedFile::fake()->create('spec.pdf', 100, 'application/pdf');
    $this->actingAs($admin)->post(route('masters.items.attachments.store', $item), [
        'file' => $doc,
        'document_type' => 'handling_instruction',
        'title' => 'Handling Guide',
    ])->assertRedirect();

    $attachment = $item->attachments()->firstOrFail();
    Storage::disk('local')->assertExists($attachment->file_path);

    // Download attachment
    $this->actingAs($admin)
        ->get(route('masters.items.attachments.download', [$item, $attachment]))
        ->assertOk();

    // Toggle status
    $this->actingAs($admin)
        ->patch(route('masters.items.toggle-status', $item), ['status' => 'inactive'])
        ->assertRedirect();
    expect($item->fresh()->status)->toBe('inactive');

    // View detail page
    $this->actingAs($admin)
        ->get(route('masters.items.show', $item))
        ->assertOk();

    // Delete attachment
    $this->actingAs($admin)
        ->delete(route('masters.items.attachments.destroy', [$item, $attachment]))
        ->assertRedirect();

    expect($item->attachments()->count())->toBe(0);
    expect($item->activityLogs()->count())->toBeGreaterThanOrEqual(4);
});

it('prevents deleting items linked to stock or transaction history', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = Item::factory()->create([
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
    ]);

    Schema::create('stock_ledgers', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('item_id');
    });
    DB::table('stock_ledgers')->insert(['item_id' => $item->id]);

    $this->actingAs($admin)
        ->delete(route('masters.items.destroy', $item))
        ->assertRedirect();

    expect(Item::query()->find($item->id))->not->toBeNull();
});
