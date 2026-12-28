<?php

use App\Enums\UserRole;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;

test('admin can download unit import template and export csv/xlsx with formula neutralization', function (): void {
    $this->seed(UnitSeeder::class);
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $piece = Unit::query()->where('unit_code', 'UOM-001')->firstOrFail();

    Unit::factory()->derivedFrom($piece)->create([
        'unit_name' => '=CMD|calc',
        'unit_symbol' => '+evil',
    ]);

    $this->actingAs($admin)
        ->get('/masters/units/import/template?format=csv')
        ->assertOk()
        ->assertHeader('content-disposition');

    $this->actingAs($admin)
        ->get('/masters/units/import/template?format=xlsx')
        ->assertOk()
        ->assertHeader('content-disposition');

    $csvResponse = $this->actingAs($admin)->get('/masters/units/export?format=csv');
    $csvResponse->assertOk();

    $content = $csvResponse->streamedContent();
    expect($content)->toContain("'=CMD|calc")
        ->and($content)->toContain("'+evil");
});

test('import preview validates rows and confirm imports topologically base before derived', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    // Put derived unit BEFORE base unit in CSV to test topological ordering!
    $csv = implode("\n", [
        'Unit Code,Unit Name,Unit Symbol,Unit Category,Is Base Unit,Base Unit,Conversion Factor,Variable Factor,Allow Decimal Quantity,Decimal Precision,Display Order,Description,Remarks,Status',
        ',Kilojoule,kJ,Energy,No,J,1000,No,Yes,2,20,,,active',
        ',Joule,J,Energy,Yes,,1,No,Yes,2,10,,,active',
        ',Bad Unit,,Energy,No,J,0,No,No,0,30,,,active',
    ]);

    $file = UploadedFile::fake()->createWithContent('units.csv', $csv);

    $previewRes = $this->actingAs($admin)
        ->postJson('/masters/units/import/preview', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('total_rows', 3)
        ->assertJsonPath('valid_count', 2)
        ->assertJsonPath('invalid_count', 1);

    $token = $previewRes->json('import_token');

    $this->actingAs($admin)
        ->postJson('/masters/units/import/confirm', ['import_token' => $token])
        ->assertOk()
        ->assertJsonPath('imported_count', 2);

    expect(Unit::query()->whereIn('unit_symbol', ['J', 'kJ'])->count())->toBe(2);

    $joule = Unit::query()->where('unit_symbol', 'J')->firstOrFail();
    $kilojoule = Unit::query()->where('unit_symbol', 'kJ')->firstOrFail();

    expect($joule->is_base_unit)->toBeTrue()
        ->and($kilojoule->is_base_unit)->toBeFalse()
        ->and($kilojoule->base_unit_id)->toBe($joule->id)
        ->and(bccomp((string) $kilojoule->conversion_factor, '1000', 10))->toBe(0);
});

test('import preview rejects invalid conversion factors and derived units referencing invalid or inactive in-batch base units', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $csv = implode("\n", [
        'Unit Code,Unit Name,Unit Symbol,Unit Category,Is Base Unit,Base Unit,Conversion Factor,Variable Factor,Allow Decimal Quantity,Decimal Precision,Display Order,Description,Remarks,Status',
        ',Candela,cd,Luminance,Yes,,1,No,Yes,2,10,,,inactive',
        ',Kilocandela,kcd,Luminance,No,cd,1000,No,Yes,2,20,,,active',
        ',,Pa,Pressure,Yes,,1,No,Yes,2,10,,,active',
        ',Kilopascal,kPa,Pressure,No,Pa,1000,No,Yes,2,20,,,active',
        ',Bad Sci,sci,Luminance,No,cd,1e5,No,Yes,2,30,,,active',
        ',Bad Max,bmax,Luminance,No,cd,100000000000000,No,Yes,2,40,,,active',
        ',Bad Prec,bprc,Luminance,No,cd,1.12345678901,No,Yes,2,50,,,active',
    ]);

    $file = UploadedFile::fake()->createWithContent('invalid-batch.csv', $csv);

    $res = $this->actingAs($admin)
        ->postJson('/masters/units/import/preview', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('total_rows', 7)
        ->assertJsonPath('valid_count', 1) // Only inactive Candela base row is valid
        ->assertJsonPath('invalid_count', 6);

    $rows = collect($res->json('rows'))->keyBy('row_number');
    expect($rows[2]['valid'])->toBeTrue()
        ->and($rows[3]['valid'])->toBeFalse() // references inactive in-batch base unit
        ->and($rows[4]['valid'])->toBeFalse() // invalid base unit (missing name)
        ->and($rows[5]['valid'])->toBeFalse() // references invalid in-batch base unit
        ->and($rows[6]['valid'])->toBeFalse() // scientific notation
        ->and($rows[7]['valid'])->toBeFalse() // >= 10^14
        ->and($rows[8]['valid'])->toBeFalse(); // > 10 fractional digits
});

test('xlsx export and xlsx import preview/confirm work end to end', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $writer = app(\App\Services\Spreadsheet\NativeSpreadsheetWriter::class);
    $xlsxPath = $writer->writeXlsx(
        [
            'Unit Code', 'Unit Name', 'Unit Symbol', 'Unit Category', 'Is Base Unit', 'Base Unit',
            'Conversion Factor', 'Variable Factor', 'Allow Decimal Quantity', 'Decimal Precision',
            'Display Order', 'Description', 'Remarks', 'Status',
        ],
        [
            ['', 'Hertz', 'Hz', 'Frequency', 'Yes', '', '1', 'No', 'Yes', '2', '10', 'Base frequency', 'SI unit', 'active'],
            ['', 'Kilohertz', 'kHz', 'Frequency', 'No', 'Hz', '1000', 'No', 'Yes', '2', '20', '1000 Hz', 'Derived', 'active'],
        ],
        'Units',
    );

    $upload = new UploadedFile(
        $xlsxPath,
        'frequency.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true,
    );

    $previewRes = $this->actingAs($admin)
        ->postJson('/masters/units/import/preview', ['file' => $upload])
        ->assertOk()
        ->assertJsonPath('valid_count', 2)
        ->assertJsonPath('invalid_count', 0);

    $this->actingAs($admin)
        ->postJson('/masters/units/import/confirm', ['import_token' => $previewRes->json('import_token')])
        ->assertOk()
        ->assertJsonPath('imported_count', 2);

    expect(Unit::query()->whereIn('unit_symbol', ['Hz', 'kHz'])->count())->toBe(2);

    $this->actingAs($admin)
        ->get('/masters/units/export?format=xlsx')
        ->assertOk()
        ->assertHeader('content-disposition');
});
