<?php

use App\Models\Unit;
use App\Models\UnitCategory;
use App\Services\UnitCategoryService;
use App\Services\UnitService;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;

test('unit seeder seeds 7 unit categories and 26 units and reconciles sequences', function (): void {
    $this->seed(UnitSeeder::class);

    expect(UnitCategory::query()->count())->toBe(7)
        ->and(Unit::query()->count())->toBe(26);

    $packaging = UnitCategory::query()->where('category_code', 'UCAT-007')->firstOrFail();
    expect($packaging->category_name)->toBe('Packaging')
        ->and($packaging->allows_standard_conversion)->toBeFalse();

    $piece = Unit::query()->where('unit_code', 'UOM-001')->firstOrFail();
    expect($piece->unit_symbol)->toBe('pcs')
        ->and($piece->is_base_unit)->toBeTrue()
        ->and($piece->allow_decimal_quantity)->toBeFalse();

    $set = Unit::query()->where('unit_code', 'UOM-002')->firstOrFail();
    expect($set->is_variable_factor)->toBeTrue()
        ->and($set->base_unit_id)->toBe($piece->id);

    $sqft = Unit::query()->where('unit_code', 'UOM-015')->firstOrFail();
    expect($sqft->unit_symbol)->toBe('ft²')
        ->and(bccomp((string) $sqft->conversion_factor, '0.09290304', 10))->toBe(0)
        ->and($sqft->decimal_precision)->toBe(4);

    $catSeq = DB::table('code_sequences')->where('key', 'unit_category')->first();
    $unitSeq = DB::table('code_sequences')->where('key', 'unit')->first();

    expect((int) $catSeq->last_number)->toBe(7)
        ->and((int) $unitSeq->last_number)->toBe(26)
        ->and(app(UnitCategoryService::class)->previewNextCode())->toBe('UCAT-008')
        ->and(app(UnitService::class)->previewNextCode())->toBe('UOM-027');
});

test('unit seeder is idempotent and preserves user edits', function (): void {
    $this->seed(UnitSeeder::class);

    $piece = Unit::query()->where('unit_code', 'UOM-001')->firstOrFail();
    $piece->update(['description' => 'Custom user description']);

    $this->seed(UnitSeeder::class);

    expect(UnitCategory::query()->count())->toBe(7)
        ->and(Unit::query()->count())->toBe(26)
        ->and($piece->fresh()->description)->toBe('Custom user description');
});
