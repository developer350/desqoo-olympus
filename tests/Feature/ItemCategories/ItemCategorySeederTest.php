<?php

use App\Models\ItemCategory;
use App\Services\ItemCategoryService;
use Database\Seeders\ItemCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('item category seeder creates 11 categories idempotently and reconciles sequence', function () {
    $this->seed(ItemCategorySeeder::class);

    expect(ItemCategory::query()->count())->toBe(11);
    expect(ItemCategory::query()->where('category_code', 'CAT-001')->value('category_name'))->toBe('Raw Materials');
    expect(ItemCategory::query()->where('category_code', 'CAT-011')->value('category_name'))->toBe('Safety & PPE');

    // Admin edits CAT-001 and soft-deletes CAT-010
    ItemCategory::query()->where('category_code', 'CAT-001')->update(['category_name' => 'Custom Raw Materials']);
    ItemCategory::query()->where('category_code', 'CAT-010')->delete();

    // Re-running seeder preserves admin edits and does not recreate soft-deleted CAT-010
    $this->seed(ItemCategorySeeder::class);

    expect(ItemCategory::withTrashed()->count())->toBe(11);
    expect(ItemCategory::query()->where('category_code', 'CAT-001')->value('category_name'))->toBe('Custom Raw Materials');
    expect(ItemCategory::query()->where('category_code', 'CAT-010')->exists())->toBeFalse();

    // Next generated code is CAT-012
    expect(app(ItemCategoryService::class)->generateNextCode())->toBe('CAT-012');
});
