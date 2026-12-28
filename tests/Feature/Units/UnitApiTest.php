<?php

use App\Enums\UserRole;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\UnitSeeder;

test('guests receive 401 json on units api', function (): void {
    $this->getJson('/api/units')->assertUnauthorized();
    $this->postJson('/api/units/convert', [])->assertUnauthorized();
});

test('api crud, options, base-units, and convert endpoints work', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();
    $gram = Unit::query()->where('unit_code', 'UOM-007')->firstOrFail();

    // Create via API
    $createRes = $this->actingAs($admin)->postJson('/api/units', [
        'unit_name' => 'Pound',
        'unit_symbol' => 'lb',
        'is_base_unit' => false,
        'base_unit_id' => $kg->id,
        'conversion_factor' => '0.45359237',
        'allow_decimal_quantity' => true,
        'decimal_precision' => 3,
    ]);

    $createRes->assertCreated()
        ->assertJsonPath('data.unit_code', 'UOM-027')
        ->assertJsonPath('data.unit_symbol', 'lb');

    $unitId = $createRes->json('data.id');

    // Update via API
    $this->actingAs($admin)
        ->putJson("/api/units/{$unitId}", [
            'unit_name' => 'Pound (US)',
            'unit_symbol' => 'lb',
            'is_base_unit' => false,
            'base_unit_id' => $kg->id,
            'conversion_factor' => '0.45359237',
            'allow_decimal_quantity' => true,
            'decimal_precision' => 4,
        ])
        ->assertOk()
        ->assertJsonPath('data.unit_name', 'Pound (US)')
        ->assertJsonPath('data.decimal_precision', 4);

    // Options & Base Units
    $this->actingAs($admin)
        ->getJson('/api/units/options')
        ->assertOk()
        ->assertJsonCount(27, 'data');

    $baseUnitsResponse = $this->actingAs($admin)
        ->getJson('/api/units/base-units')
        ->assertOk()
        ->assertJsonCount(7, 'data');

    expect(collect($baseUnitsResponse->json('data'))->contains('unit_symbol', 'kg'))->toBeTrue();

    // Convert valid
    $this->actingAs($admin)
        ->postJson('/api/units/convert', [
            'quantity' => '2.5',
            'from_unit_id' => $kg->id,
            'to_unit_id' => $gram->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.converted_quantity', '2500.00');

    // Convert cross-category -> 422
    $metre = Unit::query()->where('unit_code', 'UOM-010')->firstOrFail();
    $this->actingAs($admin)
        ->postJson('/api/units/convert', [
            'quantity' => '1',
            'from_unit_id' => $kg->id,
            'to_unit_id' => $metre->id,
        ])
        ->assertUnprocessable();

    // Delete via API
    $this->actingAs($admin)
        ->deleteJson("/api/units/{$unitId}")
        ->assertOk();
});


test('api rejects invalid conversion_factor bounds, oversized convert quantity, and unsupported export format', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $kg = Unit::query()->where('unit_code', 'UOM-006')->firstOrFail();
    $gram = Unit::query()->where('unit_code', 'UOM-007')->firstOrFail();

    foreach (['100000000000000', '1.12345678901', '1e5'] as $badFactor) {
        $this->actingAs($admin)
            ->postJson('/api/units', [
                'unit_name' => 'Bad Factor Unit',
                'unit_symbol' => 'bfu',
                'is_base_unit' => false,
                'base_unit_id' => $kg->id,
                'conversion_factor' => $badFactor,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conversion_factor']);

        $this->actingAs($admin)
            ->putJson("/api/units/{$gram->id}", [
                'unit_name' => 'Gram',
                'unit_symbol' => 'g',
                'is_base_unit' => false,
                'base_unit_id' => $kg->id,
                'conversion_factor' => $badFactor,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conversion_factor']);
    }

    foreach ([str_repeat('9', 33), '1e10', '1.12345678901'] as $badQty) {
        $this->actingAs($admin)
            ->postJson('/api/units/convert', [
                'quantity' => $badQty,
                'from_unit_id' => $kg->id,
                'to_unit_id' => $gram->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);
    }

    $this->actingAs($admin)
        ->getJson('/api/units/export?format=pdf')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['format']);
});

test('api units index avoids n+1 item_categories count queries', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    \Illuminate\Support\Facades\DB::flushQueryLog();
    \Illuminate\Support\Facades\DB::enableQueryLog();

    $this->actingAs($admin)
        ->getJson('/api/units?per_page=50')
        ->assertOk();

    $queries = \Illuminate\Support\Facades\DB::getQueryLog();
    \Illuminate\Support\Facades\DB::disableQueryLog();

    $itemCategoryCountQueries = array_filter($queries, static function (array $q): bool {
        $sql = strtolower($q['query'] ?? '');

        return str_contains($sql, 'item_categories')
            && ! str_contains($sql, 'from "units"')
            && ! str_contains($sql, 'from `units`');
    });

    expect($itemCategoryCountQueries)->toBeEmpty();
});
