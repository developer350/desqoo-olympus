<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\ItemCategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('circular hierarchy is prevented and reparenting cascades category levels', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $service = app(ItemCategoryService::class);

    $l1 = $service->create(['category_name' => 'Raw Materials'], $admin);
    $l2 = $service->create(['category_name' => 'Metals', 'parent_id' => $l1->id], $admin);
    $l3 = $service->create(['category_name' => 'Steel', 'parent_id' => $l2->id], $admin);
    $l4 = $service->create(['category_name' => 'Steel Tubes', 'parent_id' => $l3->id], $admin);

    expect($l4->category_level)->toBe(4);
    expect($l4->full_path)->toBe('Raw Materials > Metals > Steel > Steel Tubes');

    // Self parent blocked
    expect(fn () => $service->update($l1, ['category_name' => 'Raw Materials', 'parent_id' => $l1->id], $admin))
        ->toThrow(ValidationException::class);

    // Descendant parent blocked
    expect(fn () => $service->update($l1, ['category_name' => 'Raw Materials', 'parent_id' => $l4->id], $admin))
        ->toThrow(ValidationException::class);

    // Reparent l2 to root -> l2=1, l3=2, l4=3
    $service->update($l2, ['category_name' => 'Metals', 'parent_id' => null], $admin);

    expect($l2->fresh()->category_level)->toBe(1);
    expect($l3->fresh()->category_level)->toBe(2);
    expect($l4->fresh()->category_level)->toBe(3);
    expect($l4->fresh()->full_path)->toBe('Metals > Steel > Steel Tubes');
});
