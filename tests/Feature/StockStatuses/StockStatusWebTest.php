<?php

use App\Enums\UserRole;
use App\Models\StockStatus;
use App\Models\StockStatusActivityLog;
use App\Models\User;
use App\Services\StockStatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders stock status index, create, show, and edit pages for authorized users', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $status = StockStatus::factory()->create([
        'status_code' => 'STS-001',
        'status_name' => 'Available',
    ]);

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/StockStatuses/Index')
            ->has('stockStatuses.data', 1)
            ->where('summary.total', 1)
            ->where('summary.active', 1)
        );

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Masters/StockStatuses/Create'));

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.show', $status))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/StockStatuses/Show')
            ->where('stockStatus.id', $status->id)
            ->where('linkedStock', [])
        );

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.edit', $status))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/StockStatuses/Edit')
            ->where('stockStatus.id', $status->id)
        );
});

it('creates, updates, deactivates, and logs activity for stock statuses', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->post(route('masters.stock-statuses.store'), [
            'status_name' => 'Pending QC',
            'description' => 'Awaiting inspection',
            'status_color' => '#3B82F6',
            'display_order' => 15,
            'status' => 'active',
            'available_for_production' => false,
            'available_for_stock_issue' => false,
            'available_for_transfer' => true,
            'available_for_dispatch' => false,
            'allow_stock_reservation' => false,
            'requires_quality_inspection' => true,
            'requires_approval_to_release' => true,
            'allow_stock_adjustment' => false,
            'remarks' => 'Created via test',
        ])
        ->assertRedirect(route('masters.stock-statuses.index'));

    $created = StockStatus::query()->where('status_name', 'Pending QC')->firstOrFail();
    expect($created->status_code)->toBe('STS-001');
    expect($created->requires_quality_inspection)->toBeTrue();
    expect($created->requires_approval_to_release)->toBeTrue();

    $this->actingAs($admin)
        ->put(route('masters.stock-statuses.update', $created), [
            'status_code' => $created->status_code,
            'status_name' => 'Pending Lab QC',
            'status_color' => '#F59E0B',
            'display_order' => 25,
            'status' => 'active',
            'available_for_production' => false,
            'available_for_stock_issue' => false,
            'available_for_transfer' => false,
            'available_for_dispatch' => false,
            'allow_stock_reservation' => false,
            'requires_quality_inspection' => true,
            'requires_approval_to_release' => true,
            'allow_stock_adjustment' => false,
        ])
        ->assertRedirect(route('masters.stock-statuses.show', $created));

    expect($created->fresh()->status_name)->toBe('Pending Lab QC');

    $this->actingAs($admin)
        ->patch(route('masters.stock-statuses.toggle-status', $created), [
            'status' => 'inactive',
        ])
        ->assertRedirect();

    expect($created->fresh()->status)->toBe('inactive');

    $actions = StockStatusActivityLog::query()
        ->where('stock_status_id', $created->id)
        ->orderBy('id')
        ->pluck('action')
        ->all();

    expect($actions)->toBe(['created', 'updated', 'deactivated']);
});

it('rejects duplicate status name, duplicate status code, invalid color, and missing required fields', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    StockStatus::factory()->create([
        'status_code' => 'STS-010',
        'status_name' => 'Quality Hold',
    ]);

    // Missing required fields
    $this->actingAs($admin)
        ->post(route('masters.stock-statuses.store'), [])
        ->assertSessionHasErrors(['status_name', 'status']);

    // Duplicate status name (case & whitespace insensitive)
    $this->actingAs($admin)
        ->post(route('masters.stock-statuses.store'), [
            'status_name' => '  quality   hold ',
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['status_name']);

    // Duplicate status code
    $this->actingAs($admin)
        ->post(route('masters.stock-statuses.store'), [
            'status_code' => 'sts-010',
            'status_name' => 'Unique Name',
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['status_code']);

    // Invalid hex color
    $this->actingAs($admin)
        ->post(route('masters.stock-statuses.store'), [
            'status_name' => 'Another Status',
            'status_color' => 'not-a-color',
            'status' => 'active',
        ])
        ->assertSessionHasErrors(['status_color']);
});

it('enforces permission restrictions across roles', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $supervisor = User::factory()->create(['role' => UserRole::Supervisor]);
    $status = StockStatus::factory()->create();

    $this->actingAs($viewer)
        ->get(route('masters.stock-statuses.index'))
        ->assertOk();

    $this->actingAs($viewer)
        ->get(route('masters.stock-statuses.create'))
        ->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('masters.stock-statuses.store'), [
            'status_name' => 'Blocked',
            'status' => 'active',
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->patch(route('masters.stock-statuses.toggle-status', $status), ['status' => 'inactive'])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->delete(route('masters.stock-statuses.destroy', $status))
        ->assertForbidden();

    $this->actingAs($supervisor)
        ->get(route('masters.stock-statuses.export', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($supervisor)
        ->delete(route('masters.stock-statuses.destroy', $status))
        ->assertForbidden();
});

it('prevents deletion when referenced by stock or transaction records', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $status = StockStatus::factory()->create();

    Schema::create('stock_balances', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('stock_status_id');
    });

    try {
        DB::table('stock_balances')->insert(['stock_status_id' => $status->id]);

        $this->actingAs($admin)
            ->delete(route('masters.stock-statuses.destroy', $status))
            ->assertSessionHasErrors(['stock_status']);

        expect(StockStatus::query()->whereKey($status->id)->exists())->toBeTrue();
    } finally {
        Schema::dropIfExists('stock_balances');
    }
});

it('enforces business validation for inactive statuses, operation permissions, and authorized release', function () {
    $service = app(StockStatusService::class);
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $manager = User::factory()->create(['role' => UserRole::ProductionManager]);

    $inactive = StockStatus::factory()->inactive()->create();
    expect(fn () => $service->assertUsableForOperation($inactive, 'production', $manager))
        ->toThrow(ValidationException::class);

    $hold = StockStatus::factory()->create([
        'available_for_production' => false,
        'available_for_transfer' => true,
        'requires_approval_to_release' => true,
    ]);

    expect(fn () => $service->assertUsableForOperation($hold, 'production', $manager))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->assertUsableForOperation($hold, 'transfer', $operator, isRelease: true))
        ->toThrow(ValidationException::class);

    $service->assertUsableForOperation($hold, 'transfer', $manager, isRelease: true);
    expect(true)->toBeTrue();
});
