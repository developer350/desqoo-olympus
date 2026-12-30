<?php

use App\Enums\ItemType as ItemTypeEnum;
use App\Models\ItemType;
use Database\Seeders\ItemTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds all 8 default item types idempotently without duplicating on repeated runs', function () {
    $this->seed(ItemTypeSeeder::class);
    expect(ItemType::query()->count())->toBe(8);

    $expected = [
        'ITP-001' => 'Raw Material',
        'ITP-002' => 'Component',
        'ITP-003' => 'Consumable',
        'ITP-004' => 'Semi-Finished Goods',
        'ITP-005' => 'Finished Goods',
        'ITP-006' => 'Spare Parts',
        'ITP-007' => 'Packing Material',
        'ITP-008' => 'Scrap Material',
    ];

    foreach ($expected as $code => $name) {
        $record = ItemType::query()->where('item_type_code', $code)->first();
        expect($record)->not->toBeNull();
        expect($record?->item_type_name)->toBe($name);
    }

    // Running seeder a second time must not create duplicates
    $this->seed(ItemTypeSeeder::class);
    expect(ItemType::query()->count())->toBe(8);
});

it('preserves existing user configurations when seeder runs again', function () {
    ItemType::factory()->create([
        'item_type_code' => 'ITP-001',
        'item_type_name' => 'Raw Material',
        'system_key' => ItemTypeEnum::RawMaterial->value,
        'description' => 'Custom user description',
        'track_serial_number' => true,
    ]);

    $this->seed(ItemTypeSeeder::class);

    expect(ItemType::query()->count())->toBe(8);
    $raw = ItemType::query()->where('system_key', ItemTypeEnum::RawMaterial->value)->first();
    expect($raw?->description)->toBe('Custom user description');
    expect($raw?->track_serial_number)->toBeTrue();
});
