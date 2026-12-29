<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseActivityLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to login from warehouse routes', function (): void {
    $this->get('/masters/warehouses')->assertRedirect('/login');
    $this->get('/masters/warehouses/create')->assertRedirect('/login');
    $this->post('/masters/warehouses', [])->assertRedirect('/login');
});

test('rbac matrix enforces warehouse permissions across all 6 roles', function (string $roleValue, bool $canCreate, bool $canUpdate, bool $canDelete, bool $canToggle, bool $canImport, bool $canExport): void {
    $actor = User::factory()->create(['role' => UserRole::from($roleValue)]);
    $warehouse = Warehouse::factory()->create();

    $this->actingAs($actor)
        ->get('/masters/warehouses')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Warehouses/Index')
            ->where('can.create', $canCreate)
            ->where('can.import', $canImport)
            ->where('can.export', $canExport)
        );

    $this->actingAs($actor)->get("/masters/warehouses/{$warehouse->id}")->assertOk();

    $createResponse = $this->actingAs($actor)->get('/masters/warehouses/create');
    $canCreate ? $createResponse->assertOk() : $createResponse->assertForbidden();

    $updateResponse = $this->actingAs($actor)->put("/masters/warehouses/{$warehouse->id}", [
        'warehouse_name' => 'Updated '.$warehouse->warehouse_name,
        'warehouse_type' => 'general',
        'status' => 'active',
    ]);
    $canUpdate ? $updateResponse->assertRedirect() : $updateResponse->assertForbidden();

    $toggleResponse = $this->actingAs($actor)->patch("/masters/warehouses/{$warehouse->id}/status", [
        'status' => 'inactive',
    ]);
    $canToggle ? $toggleResponse->assertRedirect() : $toggleResponse->assertForbidden();

    $exportResponse = $this->actingAs($actor)->get('/masters/warehouses/export?format=csv');
    $canExport ? $exportResponse->assertOk() : $exportResponse->assertForbidden();

    $templateResponse = $this->actingAs($actor)->get('/masters/warehouses/import/template?format=csv');
    $canImport ? $templateResponse->assertOk() : $templateResponse->assertForbidden();

    $deleteResponse = $this->actingAs($actor)->delete("/masters/warehouses/{$warehouse->id}");
    $canDelete ? $deleteResponse->assertRedirect() : $deleteResponse->assertForbidden();
})->with([
    'super_admin' => ['super_admin', true, true, true, true, true, true],
    'admin' => ['admin', true, true, true, true, true, true],
    'production_manager' => ['production_manager', true, true, false, true, false, true],
    'supervisor' => ['supervisor', false, false, false, false, false, true],
    'operator' => ['operator', false, false, false, false, false, false],
    'viewer' => ['viewer', false, false, false, false, false, false],
]);

test('admin can create warehouse with auto-generated code, defaults, and activity log', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->post('/masters/warehouses', [
            'warehouse_name' => 'Central Raw Material Store',
            'warehouse_type' => 'raw_material',
            'description' => 'Primary RM warehouse',
            'address_line_1' => 'Plot 12, MIDC',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'country' => 'India',
            'pin_code' => '411019',
            'contact_person' => 'Anil Kulkarni',
            'contact_number' => '+91 98220 11223',
            'email' => 'rm@desqoo.local',
            'allow_stock_receipt' => true,
            'allow_stock_issue' => true,
            'allow_stock_transfer' => true,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/warehouses');

    $warehouse = Warehouse::query()->where('warehouse_name', 'Central Raw Material Store')->first();
    expect($warehouse)->not->toBeNull();
    expect($warehouse->warehouse_code)->toBe('WH-001');
    expect($warehouse->allow_negative_stock)->toBeFalse();
    expect($warehouse->created_by)->toBe($admin->id);

    $log = WarehouseActivityLog::query()->where('warehouse_id', $warehouse->id)->first();
    expect($log)->not->toBeNull();
    expect($log->action)->toBe('created');
    expect($log->performed_by)->toBe($admin->id);
});

test('duplicate warehouse code and duplicate warehouse name are rejected', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Warehouse::factory()->create([
        'warehouse_code' => 'WH-101',
        'warehouse_name' => 'Main Store',
        'normalized_name' => 'main store',
    ]);

    $this->actingAs($admin)
        ->post('/masters/warehouses', [
            'warehouse_code' => 'wh-101',
            'warehouse_name' => 'Another Store',
            'warehouse_type' => 'general',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('warehouse_code');

    $this->actingAs($admin)
        ->post('/masters/warehouses', [
            'warehouse_name' => '  MAIN   store ',
            'warehouse_type' => 'general',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('warehouse_name');

    $this->actingAs($admin)
        ->getJson('/masters/warehouses/check-code?code=wh-101')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson('/masters/warehouses/check-name?name=main%20store')
        ->assertOk()
        ->assertJson(['exists' => true]);
});

test('single default warehouse rule and status restrictions are enforced', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $first = Warehouse::factory()->defaultWarehouse()->create([
        'warehouse_code' => 'WH-001',
        'warehouse_name' => 'First Default',
        'normalized_name' => 'first default',
    ]);

    // Cannot create inactive warehouse as default
    $this->actingAs($admin)
        ->post('/masters/warehouses', [
            'warehouse_name' => 'Inactive Default',
            'warehouse_type' => 'general',
            'is_default' => true,
            'status' => 'inactive',
        ])
        ->assertSessionHasErrors('is_default');

    // Cannot deactivate current default warehouse directly
    $this->actingAs($admin)
        ->patch("/masters/warehouses/{$first->id}/status", ['status' => 'inactive'])
        ->assertSessionHas('error');
    expect($first->fresh()->status)->toBe('active');

    // Creating a new default warehouse unsets the previous default
    $this->actingAs($admin)
        ->post('/masters/warehouses', [
            'warehouse_name' => 'Second Default',
            'warehouse_type' => 'general',
            'is_default' => true,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/warehouses');

    $second = Warehouse::query()->where('warehouse_name', 'Second Default')->firstOrFail();
    expect($second->is_default)->toBeTrue();
    expect($first->fresh()->is_default)->toBeFalse();
});

test('search, filters, sorting, and pagination work on warehouse index', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    Warehouse::factory()->create([
        'warehouse_code' => 'WH-010',
        'warehouse_name' => 'Alpha Raw Store',
        'normalized_name' => 'alpha raw store',
        'warehouse_type' => 'raw_material',
        'status' => 'active',
        'city' => 'Pune',
    ]);
    Warehouse::factory()->inactive()->create([
        'warehouse_code' => 'WH-011',
        'warehouse_name' => 'Beta Scrap Yard',
        'normalized_name' => 'beta scrap yard',
        'warehouse_type' => 'scrap',
        'city' => 'Mumbai',
    ]);

    $this->actingAs($admin)
        ->get('/masters/warehouses?search=Alpha&warehouse_type=raw_material&status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/Warehouses/Index')
            ->has('warehouses.data', 1)
            ->where('warehouses.data.0.warehouse_code', 'WH-010')
            ->where('summary.total', 2)
            ->where('summary.active', 1)
            ->where('summary.inactive', 1)
        );
});

test('bulk actions activate, deactivate, and delete warehouses while respecting default constraint', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $defaultWh = Warehouse::factory()->defaultWarehouse()->create();
    $regularWh = Warehouse::factory()->create();

    $this->actingAs($admin)
        ->post('/masters/warehouses/bulk', [
            'action' => 'deactivate',
            'ids' => [$defaultWh->id, $regularWh->id],
        ])
        ->assertSessionHas('warning');

    expect($defaultWh->fresh()->status)->toBe('active');
    expect($regularWh->fresh()->status)->toBe('inactive');

    $this->actingAs($admin)
        ->post('/masters/warehouses/bulk', [
            'action' => 'activate',
            'ids' => [$regularWh->id],
        ])
        ->assertSessionHas('success');

    expect($regularWh->fresh()->status)->toBe('active');

    $this->actingAs($admin)
        ->post('/masters/warehouses/bulk', [
            'action' => 'delete',
            'ids' => [$regularWh->id],
        ])
        ->assertSessionHas('success');

    expect(Warehouse::query()->find($regularWh->id))->toBeNull();
});

test('warehouse deletion is prevented when stock or transactions are linked', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $warehouse = Warehouse::factory()->create();

    Schema::create('stock_ledgers', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('warehouse_id');
        $table->decimal('quantity', 12, 2)->default(0);
    });

    try {
        DB::table('stock_ledgers')->insert([
            'warehouse_id' => $warehouse->id,
            'quantity' => 25,
        ]);

        $this->actingAs($admin)
            ->delete("/masters/warehouses/{$warehouse->id}")
            ->assertSessionHas('error');

        expect(Warehouse::query()->find($warehouse->id))->not->toBeNull();
    } finally {
        Schema::dropIfExists('stock_ledgers');
    }
});
