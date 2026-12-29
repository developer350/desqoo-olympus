<?php

use App\Enums\UserRole;
use App\Models\StockStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('supports full CRUD and selectable transaction options via API', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $createResponse = $this->actingAs($admin)
        ->postJson(route('api.stock-statuses.store'), [
            'status_name' => 'API Available',
            'status' => 'active',
            'available_for_production' => true,
            'available_for_stock_issue' => true,
            'available_for_transfer' => true,
            'available_for_dispatch' => true,
        ])
        ->assertCreated();

    $id = $createResponse->json('data.id');
    expect($createResponse->json('data.status_code'))->toBe('STS-001');

    StockStatus::factory()->inactive()->create([
        'status_name' => 'Inactive Status',
        'available_for_production' => true,
    ]);

    // Options endpoint excludes inactive statuses
    $optionsResponse = $this->actingAs($admin)
        ->getJson(route('api.stock-statuses.options', ['operation' => 'production']))
        ->assertOk();

    $names = collect($optionsResponse->json('data'))->pluck('status_name')->all();
    expect($names)->toContain('API Available')
        ->not->toContain('Inactive Status');

    $this->actingAs($admin)
        ->patchJson(route('api.stock-statuses.toggle-status', $id), ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    $this->actingAs($admin)
        ->deleteJson(route('api.stock-statuses.destroy', $id))
        ->assertOk();

    expect(StockStatus::query()->whereKey($id)->exists())->toBeFalse();
});
