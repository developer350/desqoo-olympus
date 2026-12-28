<?php

use App\Enums\UserRole;
use App\Models\ItemCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to login on web item category routes', function () {
    $this->get('/masters/item-categories')->assertRedirect('/login');
    $this->get('/masters/item-categories/create')->assertRedirect('/login');
    $this->post('/masters/item-categories', [])->assertRedirect('/login');
});

test('all active roles can view item category index and show pages', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);
    $category = ItemCategory::factory()->create();

    $this->actingAs($user)
        ->get('/masters/item-categories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/ItemCategories/Index')
            ->has('categories.data', 1)
            ->has('summary')
        );

    $this->actingAs($user)
        ->get("/masters/item-categories/{$category->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/ItemCategories/Show')
            ->where('category.id', $category->id)
        );
})->with([
    UserRole::SuperAdmin,
    UserRole::Admin,
    UserRole::ProductionManager,
    UserRole::Supervisor,
    UserRole::Operator,
    UserRole::Viewer,
]);

test('authorized user can create parent and subcategory with auto code and level', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Raw Materials',
            'default_item_type' => 'raw_material',
            'track_inventory' => true,
            'status' => 'active',
        ])
        ->assertRedirect('/masters/item-categories');

    $parent = ItemCategory::query()->where('category_name', 'Raw Materials')->firstOrFail();
    expect($parent->category_code)->toBe('CAT-001');
    expect($parent->category_level)->toBe(1);
    expect($parent->created_by)->toBe($admin->id);

    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Steel Materials',
            'parent_id' => $parent->id,
            'default_item_type' => 'raw_material',
            'save_and_another' => true,
        ])
        ->assertRedirect('/masters/item-categories/create');

    $child = ItemCategory::query()->where('category_name', 'Steel Materials')->firstOrFail();
    expect($child->category_code)->toBe('CAT-002');
    expect($child->category_level)->toBe(2);
    expect($child->parent_id)->toBe($parent->id);
});

test('category image can be uploaded, replaced, and removed safely', function () {
    Storage::fake('public');
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $file1 = UploadedFile::fake()->image('cat1.png', 200, 200);
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Fasteners',
            'category_image' => $file1,
        ])
        ->assertRedirect('/masters/item-categories');

    $category = ItemCategory::query()->where('category_name', 'Fasteners')->firstOrFail();
    $firstPath = $category->category_image;
    expect($firstPath)->not->toBeNull();
    Storage::disk('public')->assertExists($firstPath);

    // Replace image via POST + _method=patch
    $file2 = UploadedFile::fake()->image('cat2.jpg', 300, 300);
    $this->actingAs($admin)
        ->post("/masters/item-categories/{$category->id}", [
            '_method' => 'patch',
            'category_name' => 'Fasteners Updated',
            'category_image' => $file2,
        ])
        ->assertRedirect('/masters/item-categories');

    $category->refresh();
    expect($category->category_image)->not->toBe($firstPath);
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($category->category_image);

    $secondPath = $category->category_image;

    // Remove image
    $this->actingAs($admin)
        ->patch("/masters/item-categories/{$category->id}", [
            'category_name' => 'Fasteners Updated',
            'remove_image' => true,
        ])
        ->assertRedirect('/masters/item-categories');

    $category->refresh();
    expect($category->category_image)->toBeNull();
    Storage::disk('public')->assertMissing($secondPath);
});

test('duplicate sibling name and duplicate code are rejected while same name under different parent is allowed', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $rootA = ItemCategory::factory()->create(['category_code' => 'CAT-001', 'category_name' => 'Metals']);
    $rootB = ItemCategory::factory()->create(['category_code' => 'CAT-002', 'category_name' => 'Plastics']);
    ItemCategory::factory()->childOf($rootA)->create(['category_code' => 'CAT-003', 'category_name' => 'Sheets']);

    // Duplicate sibling name (case-insensitive & extra spaces)
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => '  sheets  ',
            'parent_id' => $rootA->id,
        ])
        ->assertSessionHasErrors('category_name');

    // Duplicate code
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_code' => 'CAT-001',
            'category_name' => 'Unique Name',
        ])
        ->assertSessionHasErrors('category_code');

    // Same name under different parent is allowed
    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Sheets',
            'parent_id' => $rootB->id,
        ])
        ->assertRedirect('/masters/item-categories');

    expect(ItemCategory::query()->where('category_name', 'Sheets')->count())->toBe(2);
});

test('deleted category name can be reused immediately', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $category = ItemCategory::factory()->create([
        'category_code' => 'CAT-001',
        'category_name' => 'Reusable Name',
    ]);

    $this->actingAs($admin)
        ->delete("/masters/item-categories/{$category->id}")
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Reusable Name',
        ])
        ->assertRedirect('/masters/item-categories')
        ->assertSessionHasNoErrors();

    expect(ItemCategory::query()->where('category_name', 'Reusable Name')->count())->toBe(1);
});

test('check-code endpoint detects duplicate category codes', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $cat = ItemCategory::factory()->create(['category_code' => 'CAT-050']);

    $this->actingAs($admin)
        ->getJson('/masters/item-categories/check-code?code=cat-050')
        ->assertOk()
        ->assertJsonPath('exists', true);

    $this->actingAs($admin)
        ->getJson("/masters/item-categories/check-code?code=CAT-050&ignore_id={$cat->id}")
        ->assertOk()
        ->assertJsonPath('exists', false);

    $this->actingAs($admin)
        ->getJson('/masters/item-categories/check-code?code=CAT-999')
        ->assertOk()
        ->assertJsonPath('exists', false);
});

test('inactive parent cannot be assigned on create or reparent', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $inactiveParent = ItemCategory::factory()->inactive()->create();

    $this->actingAs($admin)
        ->post('/masters/item-categories', [
            'category_name' => 'Sub Under Inactive',
            'parent_id' => $inactiveParent->id,
        ])
        ->assertSessionHasErrors('parent_id');
});

test('search, filters, and pagination work on index page', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $parent = ItemCategory::factory()->create([
        'category_code' => 'CAT-001',
        'category_name' => 'Raw Metals',
        'default_item_type' => 'raw_material',
        'status' => 'active',
    ]);
    ItemCategory::factory()->childOf($parent)->inactive()->create([
        'category_code' => 'CAT-002',
        'category_name' => '100% Steel_Coil',
        'default_item_type' => 'component',
    ]);

    // Search with LIKE wildcard characters
    $this->actingAs($admin)
        ->get('/masters/item-categories?search=100%25%20Steel_Coil')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('categories.data', 1)
            ->where('categories.data.0.category_code', 'CAT-002')
        );

    // Filter by status & item type
    $this->actingAs($admin)
        ->get('/masters/item-categories?status=inactive&default_item_type=component')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('categories.data', 1)
            ->where('categories.data.0.category_code', 'CAT-002')
        );
});

test('status toggle and deletion restrictions work as expected', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $parent = ItemCategory::factory()->create(['status' => 'active']);
    $child = ItemCategory::factory()->childOf($parent)->create(['status' => 'active']);

    // Toggle status
    $this->actingAs($admin)
        ->patch("/masters/item-categories/{$child->id}/status", ['status' => 'inactive'])
        ->assertRedirect();
    expect($child->fresh()->status)->toBe('inactive');

    // Cannot delete parent while child exists
    $this->actingAs($admin)
        ->from('/masters/item-categories')
        ->delete("/masters/item-categories/{$parent->id}")
        ->assertRedirect('/masters/item-categories')
        ->assertSessionHas('error');
    expect(ItemCategory::query()->find($parent->id))->not->toBeNull();

    // Delete child succeeds
    $this->actingAs($admin)
        ->delete("/masters/item-categories/{$child->id}")
        ->assertRedirect();
    expect(ItemCategory::query()->find($child->id))->toBeNull();
    expect(ItemCategory::withTrashed()->find($child->id))->not->toBeNull();

    // If future items table exists with linked item, parent deletion is blocked
    Schema::create('items', function ($table): void {
        $table->id();
        $table->unsignedBigInteger('category_id');
        $table->softDeletes();
    });
    DB::table('items')->insert(['category_id' => $parent->id]);

    $this->actingAs($admin)
        ->delete("/masters/item-categories/{$parent->id}")
        ->assertSessionHas('error');
    expect(ItemCategory::query()->find($parent->id))->not->toBeNull();

    Schema::dropIfExists('items');
});

test('unauthorized roles cannot create, update, toggle status, or delete categories', function () {
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);
    $supervisor = User::factory()->create(['role' => UserRole::Supervisor]);
    $pm = User::factory()->create(['role' => UserRole::ProductionManager]);
    $category = ItemCategory::factory()->create();

    $this->actingAs($viewer)->get('/masters/item-categories/create')->assertForbidden();
    $this->actingAs($viewer)->post('/masters/item-categories', ['category_name' => 'Test'])->assertForbidden();
    $this->actingAs($supervisor)->patch("/masters/item-categories/{$category->id}", ['category_name' => 'X'])->assertForbidden();
    $this->actingAs($supervisor)->patch("/masters/item-categories/{$category->id}/status", ['status' => 'inactive'])->assertForbidden();
    $this->actingAs($pm)->delete("/masters/item-categories/{$category->id}")->assertForbidden();
});

test('bulk actions activate, deactivate, and delete categories while respecting dependencies and rbac', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $pm = User::factory()->create(['role' => UserRole::ProductionManager]);
    $viewer = User::factory()->create(['role' => UserRole::Viewer]);

    $cat1 = ItemCategory::factory()->create(['status' => 'active']);
    $cat2 = ItemCategory::factory()->inactive()->create();
    $parent = ItemCategory::factory()->create(['status' => 'active']);
    $child = ItemCategory::factory()->childOf($parent)->create(['status' => 'active']);

    // Viewer cannot bulk toggle or delete
    $this->actingAs($viewer)
        ->post('/masters/item-categories/bulk', ['action' => 'deactivate', 'ids' => [$cat1->id]])
        ->assertForbidden();

    // ProductionManager can bulk activate/deactivate, but cannot bulk delete
    $this->actingAs($pm)
        ->post('/masters/item-categories/bulk', ['action' => 'delete', 'ids' => [$cat1->id]])
        ->assertForbidden();

    $this->actingAs($pm)
        ->post('/masters/item-categories/bulk', ['action' => 'activate', 'ids' => [$cat1->id, $cat2->id]])
        ->assertRedirect();
    expect($cat2->fresh()->status)->toBe('active');

    // Admin bulk deactivates cat1 and cat2
    $this->actingAs($admin)
        ->post('/masters/item-categories/bulk', ['action' => 'deactivate', 'ids' => [$cat1->id, $cat2->id]])
        ->assertRedirect();
    expect($cat1->fresh()->status)->toBe('inactive');
    expect($cat2->fresh()->status)->toBe('inactive');

    // Admin bulk deletes parent (has child -> skipped) and cat1 (deleted)
    $this->actingAs($admin)
        ->post('/masters/item-categories/bulk', ['action' => 'delete', 'ids' => [$parent->id, $cat1->id]])
        ->assertRedirect()
        ->assertSessionHas('warning');

    expect(ItemCategory::query()->find($cat1->id))->toBeNull();
    expect(ItemCategory::query()->find($parent->id))->not->toBeNull();
    expect($child->fresh())->not->toBeNull();
});

test('pagination, parent_id filter, edit page, reactivation, reparenting, immutability, and invalid import handling work', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $rootA = ItemCategory::factory()->create([
        'category_code' => 'CAT-001',
        'category_name' => 'Alpha Root',
        'display_order' => 1,
        'status' => 'active',
    ]);
    $inactiveParent = ItemCategory::factory()->inactive()->create([
        'category_code' => 'CAT-002',
        'category_name' => 'Inactive Root',
        'display_order' => 2,
    ]);
    $child = ItemCategory::factory()->childOf($rootA)->create([
        'category_code' => 'CAT-003',
        'category_name' => 'Alpha Child',
        'display_order' => 3,
        'status' => 'inactive',
    ]);

    for ($i = 4; $i <= 14; $i++) {
        ItemCategory::factory()->create([
            'category_code' => sprintf('CAT-%03d', $i),
            'category_name' => "Extra Category {$i}",
            'display_order' => $i,
        ]);
    }

    // 1. Pagination (?page=2, per_page=10, meta counts)
    $this->actingAs($admin)
        ->get('/masters/item-categories?per_page=10&page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('categories.data', 4)
            ->where('categories.meta.current_page', 2)
            ->where('categories.meta.per_page', 10)
            ->where('categories.meta.total', 14)
        );

    // 2. parent_id filter on index (root and specific parent)
    $this->actingAs($admin)
        ->get("/masters/item-categories?parent_id={$rootA->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('categories.data', 1)
            ->where('categories.data.0.category_code', 'CAT-003')
        );

    // 3. GET /masters/item-categories/{id}/edit
    $this->actingAs($admin)
        ->get("/masters/item-categories/{$child->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Masters/ItemCategories/Edit')
            ->where('category.id', $child->id)
            ->where('category.category_code', 'CAT-003')
        );

    // 4. PATCH reparenting to an inactive parent is rejected
    $this->actingAs($admin)
        ->patch("/masters/item-categories/{$child->id}", [
            'category_name' => 'Alpha Child',
            'parent_id' => $inactiveParent->id,
        ])
        ->assertSessionHasErrors('parent_id');

    // 5. PATCH reactivation (inactive -> active)
    $this->actingAs($admin)
        ->patch("/masters/item-categories/{$child->id}/status", ['status' => 'active'])
        ->assertRedirect();
    expect($child->fresh()->status)->toBe('active');

    // 6. category_code immutability on PATCH
    $this->actingAs($admin)
        ->patch("/masters/item-categories/{$child->id}", [
            'category_code' => 'CAT-999',
            'category_name' => 'Alpha Child Updated',
            'parent_id' => $rootA->id,
        ])
        ->assertRedirect('/masters/item-categories');
    expect($child->fresh()->category_code)->toBe('CAT-003')
        ->and($child->fresh()->category_name)->toBe('Alpha Child Updated');

    // 7. Corrupted .xlsx and .txt file uploads return 422 (not 500) on import/preview
    $corruptedXlsx = UploadedFile::fake()->createWithContent('bad.xlsx', 'not-a-zip-archive');
    $this->actingAs($admin)
        ->postJson('/masters/item-categories/import/preview', ['file' => $corruptedXlsx])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    $txtFile = UploadedFile::fake()->createWithContent('notes.txt', "Category Name\nTest");
    $this->actingAs($admin)
        ->postJson('/masters/item-categories/import/preview', ['file' => $txtFile])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});
