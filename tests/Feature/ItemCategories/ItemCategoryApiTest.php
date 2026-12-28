<?php

use App\Enums\UserRole;
use App\Models\ItemCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests receive json 401 on api item category routes', function () {
    $this->get('/api/item-categories')->assertUnauthorized();
    $this->post('/api/item-categories', [])->assertUnauthorized();
});

test('api crud, tree, parents, children, and status endpoints work', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    // Store root
    $createRes = $this->actingAs($admin)
        ->postJson('/api/item-categories', [
            'category_name' => 'Raw Materials',
            'default_item_type' => 'raw_material',
        ])
        ->assertCreated()
        ->assertJsonPath('data.category_code', 'CAT-001');

    $rootId = $createRes->json('data.id');

    // Store child
    $childRes = $this->actingAs($admin)
        ->postJson('/api/item-categories', [
            'category_name' => 'Steel Tubes',
            'parent_id' => $rootId,
        ])
        ->assertCreated()
        ->assertJsonPath('data.category_level', 2);

    $childId = $childRes->json('data.id');

    // List
    $this->actingAs($admin)
        ->getJson('/api/item-categories')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Show
    $this->actingAs($admin)
        ->getJson("/api/item-categories/{$childId}")
        ->assertOk()
        ->assertJsonPath('data.full_path', 'Raw Materials > Steel Tubes');

    // Update
    $this->actingAs($admin)
        ->patchJson("/api/item-categories/{$childId}", [
            'category_name' => 'Seamless Steel Tubes',
        ])
        ->assertOk()
        ->assertJsonPath('data.category_name', 'Seamless Steel Tubes');

    // Toggle status
    $this->actingAs($admin)
        ->patchJson("/api/item-categories/{$childId}/status", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    // Children
    $this->actingAs($admin)
        ->getJson("/api/item-categories/{$rootId}/children")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Tree
    $this->actingAs($admin)
        ->getJson('/api/item-categories/tree')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(1, 'data.0.children');

    // Parents (excluding root excludes root and its descendant)
    $this->actingAs($admin)
        ->getJson("/api/item-categories/parents?exclude_id={$rootId}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Delete parent blocked (422)
    $this->actingAs($admin)
        ->deleteJson("/api/item-categories/{$rootId}")
        ->assertUnprocessable();

    // Delete child then parent
    $this->actingAs($admin)
        ->deleteJson("/api/item-categories/{$childId}")
        ->assertOk();

    $this->actingAs($admin)
        ->deleteJson("/api/item-categories/{$rootId}")
        ->assertOk();
});

test('api enforces role permissions', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $pm = User::factory()->create(['role' => UserRole::ProductionManager]);
    $category = ItemCategory::factory()->create();

    $this->actingAs($viewer)->getJson('/api/item-categories')->assertOk();
    $this->actingAs($viewer)->postJson('/api/item-categories', ['category_name' => 'X'])->assertForbidden();
    $this->actingAs($pm)->postJson('/api/item-categories', ['category_name' => 'PM Cat'])->assertCreated();
    $this->actingAs($pm)->deleteJson("/api/item-categories/{$category->id}")->assertForbidden();
});
