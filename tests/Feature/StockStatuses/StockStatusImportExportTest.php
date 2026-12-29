<?php

use App\Enums\UserRole;
use App\Models\StockStatus;
use App\Models\User;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

it('downloads import templates and exports stock statuses in csv and xlsx formats', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    StockStatus::factory()->create([
        'status_code' => 'STS-001',
        'status_name' => 'Available',
    ]);

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.import.template', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.import.template', ['format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.export', ['format' => 'csv']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('masters.stock-statuses.export', ['format' => 'xlsx']))
        ->assertOk();
});

it('validates import rows, reports row and column errors, skips invalid rows, and auto-generates blank codes', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    StockStatus::factory()->create([
        'status_code' => 'STS-001',
        'status_name' => 'Available',
    ]);

    $headers = [
        'Status Code',
        'Status Name',
        'Description',
        'Status Color',
        'Display Order',
        'Available for Production',
        'Available for Stock Issue',
        'Available for Transfer',
        'Available for Dispatch',
        'Allow Stock Reservation',
        'Requires Quality Inspection',
        'Requires Approval to Release',
        'Allow Stock Adjustment',
        'Remarks',
        'Status',
    ];

    $rows = [
        // Row 2: Valid with blank code -> auto-generated
        ['', 'Lab Hold', 'QC Lab', '#3B82F6', 20, 'No', 'No', 'Yes', 'No', 'No', 'Yes', 'Yes', 'No', '', 'active'],
        // Row 3: Invalid - duplicate name in DB
        ['STS-099', 'Available', '', '#10B981', 10, 'Yes', 'Yes', 'Yes', 'Yes', 'Yes', 'No', 'No', 'Yes', '', 'active'],
        // Row 4: Invalid - missing name & invalid color
        ['STS-100', '', '', 'invalid', 10, 'Yes', 'No', 'No', 'No', 'No', 'No', 'No', 'No', '', 'active'],
    ];

    $path = app(NativeSpreadsheetWriter::class)->writeXlsx($headers, $rows, 'Import');
    $file = new UploadedFile($path, 'stock-statuses.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $preview = $this->actingAs($admin)
        ->postJson(route('masters.stock-statuses.import.preview'), ['file' => $file])
        ->assertOk();

    expect($preview->json('total_rows'))->toBe(3);
    expect($preview->json('valid_count'))->toBe(1);
    expect($preview->json('invalid_count'))->toBe(2);
    expect($preview->json('invalid_rows.0.row'))->toBe(3);
    expect($preview->json('invalid_rows.0.errors.0.column'))->toBe('Status Name');
    expect($preview->json('invalid_rows.1.row'))->toBe(4);

    $token = $preview->json('token');

    $this->actingAs($admin)
        ->postJson(route('masters.stock-statuses.import.confirm'), ['token' => $token])
        ->assertOk()
        ->assertJsonPath('imported_count', 1);

    $imported = StockStatus::query()->where('status_name', 'Lab Hold')->first();
    expect($imported)->not->toBeNull();
    expect($imported->status_code)->toBe('STS-002');
    expect(StockStatus::query()->count())->toBe(2);
});
