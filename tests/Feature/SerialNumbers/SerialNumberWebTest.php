<?php

use App\Enums\SerialLifecycleStatus;
use App\Enums\UserRole;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemType;
use App\Models\SerialNumber;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(ItemCategorySeeder::class);
    $this->seed(StockStatusSeeder::class);
    $this->seed(ItemTypeSeeder::class);
});

function createTrackedItem(array $overrides = []): Item
{
    return Item::factory()->create(array_merge([
        'item_category_id' => ItemCategory::query()->first()->id,
        'item_type_id' => ItemType::query()->first()->id,
        'stock_uom_id' => Unit::query()->first()->id,
        'track_serial_number' => true,
        'status' => 'active',
    ], $overrides));
}

it('redirects guests from serial number master web routes', function (): void {
    $this->get(route('masters.serial-numbers.index'))->assertRedirect(route('login'));
    $this->get(route('masters.serial-numbers.create'))->assertRedirect(route('login'));
    $this->post(route('masters.serial-numbers.store'), [])->assertRedirect(route('login'));
});

it('enforces rbac permissions across all 6 roles', function (UserRole $role, bool $canCreate, bool $canDelete): void {
    $user = User::factory()->create(['role' => $role, 'is_active' => true]);

    $this->actingAs($user)->get(route('masters.serial-numbers.index'))->assertOk();

    if ($canCreate) {
        $this->actingAs($user)->get(route('masters.serial-numbers.create'))->assertOk();
    } else {
        $this->actingAs($user)->get(route('masters.serial-numbers.create'))->assertForbidden();
        $this->actingAs($user)->post(route('masters.serial-numbers.store'), [])->assertForbidden();
    }

    $item = createTrackedItem();
    $serial = SerialNumber::factory()->create(['item_id' => $item->id]);

    if ($canDelete) {
        $this->actingAs($user)->delete(route('masters.serial-numbers.destroy', $serial))->assertRedirect();
    } else {
        $this->actingAs($user)->delete(route('masters.serial-numbers.destroy', $serial))->assertForbidden();
    }
})->with([
    'super_admin' => [UserRole::SuperAdmin, true, true],
    'admin' => [UserRole::Admin, true, true],
    'production_manager' => [UserRole::ProductionManager, true, false],
    'supervisor' => [UserRole::Supervisor, false, false],
    'operator' => [UserRole::Operator, false, false],
    'viewer' => [UserRole::Viewer, false, false],
]);

it('creates a serial number with system-managed quantity, history, and activity log', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = createTrackedItem();
    $warehouse = Warehouse::factory()->create(['status' => 'active']);
    $location = StorageLocation::factory()->create(['warehouse_id' => $warehouse->id, 'status' => 'active']);
    $rack = WarehouseRack::factory()->create([
        'warehouse_id' => $warehouse->id,
        'master_storage_location_id' => $location->id,
        'status' => 'active',
    ]);
    $stockStatus = StockStatus::query()->first();

    $response = $this->actingAs($admin)->post(route('masters.serial-numbers.store'), [
        'serial_number' => 'SN-2026-1001',
        'item_id' => $item->id,
        'internal_reference' => 'INT-1001',
        'lifecycle_status' => 'created',
        'warehouse_id' => $warehouse->id,
        'storage_location_id' => $location->id,
        'rack_id' => $rack->id,
        'stock_status_id' => $stockStatus?->id,
    ]);

    $serial = SerialNumber::query()->where('serial_number', 'SN-2026-1001')->first();
    expect($serial)->not->toBeNull();
    expect((string) $serial->current_quantity)->toBe('0.0000');
    expect($serial->lifecycle_status)->toBe(SerialLifecycleStatus::Created);
    expect($serial->statusHistories()->count())->toBe(1);
    expect($serial->activityLogs()->count())->toBe(1);

    $response->assertRedirect(route('masters.serial-numbers.show', $serial->id));
});

it('auto-generates read-only sequential serial codes while storing user-entered serial numbers', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = createTrackedItem();

    $this->actingAs($admin)->post(route('masters.serial-numbers.store'), [
        'serial_number' => 'MFG-A-1001',
        'serial_code' => 'CUSTOM-OVERRIDE',
        'item_id' => $item->id,
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('masters.serial-numbers.store'), [
        'serial_number' => 'MFG-A-1002',
        'item_id' => $item->id,
    ])->assertRedirect();

    $first = SerialNumber::query()->where('serial_number', 'MFG-A-1001')->first();
    $second = SerialNumber::query()->where('serial_number', 'MFG-A-1002')->first();

    expect($first?->serial_code)->toBe('SN-0001');
    expect($second?->serial_code)->toBe('SN-0002');
});

it('prevents duplicate serial numbers', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = createTrackedItem();
    SerialNumber::factory()->create([
        'serial_number' => 'SN-DUP-001',
        'item_id' => $item->id,
    ]);

    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.store'), [
            'serial_number' => 'sn-dup-001',
            'item_id' => $item->id,
        ])
        ->assertSessionHasErrors('serial_number');
});

it('validates inactive items and location hierarchy', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $inactiveItem = createTrackedItem(['status' => 'inactive']);
    $activeItem = createTrackedItem(['track_serial_number' => false]);

    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.store'), [
            'serial_number' => 'SN-ERR-2',
            'item_id' => $inactiveItem->id,
        ])
        ->assertSessionHasErrors('item_id');

    $wh1 = Warehouse::factory()->create(['status' => 'active']);
    $wh2 = Warehouse::factory()->create(['status' => 'active']);
    $locInWh2 = StorageLocation::factory()->create(['warehouse_id' => $wh2->id, 'status' => 'active']);

    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.store'), [
            'serial_number' => 'SN-ERR-3',
            'item_id' => $activeItem->id,
            'warehouse_id' => $wh1->id,
            'storage_location_id' => $locInWh2->id,
        ])
        ->assertSessionHasErrors('storage_location_id');
});

it('enforces controlled lifecycle transitions and prevents deleting serials with history', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = createTrackedItem();
    $serial = SerialNumber::factory()->create([
        'item_id' => $item->id,
        'lifecycle_status' => SerialLifecycleStatus::Created->value,
    ]);

    // Cannot jump directly from Created to Available or Dispatched
    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.transition', $serial), [
            'lifecycle_status' => SerialLifecycleStatus::Available->value,
        ])
        ->assertSessionHasErrors('lifecycle_status');

    // Valid transition: Created -> Under Inspection -> Available
    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.transition', $serial), [
            'lifecycle_status' => SerialLifecycleStatus::UnderInspection->value,
            'reason' => 'QC check',
        ])
        ->assertRedirect();

    $serial->refresh();
    expect($serial->lifecycle_status)->toBe(SerialLifecycleStatus::UnderInspection);
    expect((string) $serial->current_quantity)->toBe('1.0000');

    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.transition', $serial), [
            'lifecycle_status' => SerialLifecycleStatus::Available->value,
            'reason' => 'QC passed',
        ])
        ->assertRedirect();

    $serial->refresh();
    expect($serial->lifecycle_status)->toBe(SerialLifecycleStatus::Available);
    expect($serial->statusHistories()->count())->toBeGreaterThanOrEqual(2);

    // Cannot delete serial with history
    $this->actingAs($admin)
        ->delete(route('masters.serial-numbers.destroy', $serial))
        ->assertSessionHas('error');
});

it('supports search by internal reference, filters, and attachments', function (): void {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    $item = createTrackedItem();
    $serial = SerialNumber::factory()->create([
        'serial_number' => 'SN-SRCH-99',
        'internal_reference' => 'REF-FINDME-99',
        'item_id' => $item->id,
    ]);

    $this->actingAs($admin)
        ->get(route('masters.serial-numbers.index', ['search' => 'REF-FINDME-99']))
        ->assertOk();

    $file = UploadedFile::fake()->create('warranty-cert.pdf', 100, 'application/pdf');
    $this->actingAs($admin)
        ->post(route('masters.serial-numbers.attachments.store', $serial), ['file' => $file])
        ->assertRedirect();

    $attachment = $serial->attachments()->first();
    expect($attachment)->not->toBeNull();

    $this->actingAs($admin)
        ->get(route('masters.serial-numbers.attachments.download', [$serial, $attachment]))
        ->assertOk();

    $this->actingAs($admin)
        ->delete(route('masters.serial-numbers.attachments.destroy', [$serial, $attachment]))
        ->assertRedirect();
});
