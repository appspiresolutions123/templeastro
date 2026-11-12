<?php

use App\Enums\Role;
use App\Models\City;
use App\Models\DataImport;
use App\Models\Festival;
use App\Models\PanchangamDay;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    City::factory()->create(['slug' => 'hyderabad', 'timezone' => 'Asia/Kolkata', 'is_panchangam_supported' => true]);
    $this->editor = User::factory()->staff(Role::ContentEditor)->create();
    $this->reviewer = User::factory()->staff(Role::ContentReviewer)->create();
});

/**
 * A Panchangam CSV with renamed headers (and one extra column) that needs mapping.
 */
function renamedPanchangamCsv(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('almanac-export.csv', implode("\n", [
        'City,Date,Convention,Time Zone,Tithi,Nakshatra,Yoga,Karana,Almanac,Rights,Editor comment',
        'hyderabad,2026-11-02,amanta,Asia/Kolkata,Dwadashi,Purva Phalguni,Indra,Kaulava,Licensed almanac,Permission ref 12,checked',
        'hyderabad,2026-11-03,amanta,Asia/Kolkata,Trayodashi,Uttara Phalguni,Vaidhriti,Taitila,Licensed almanac,Permission ref 12,',
    ])."\n");
}

/**
 * The mapping a reviewer confirms for renamedPanchangamCsv().
 *
 * @return array<string, string|null>
 */
function confirmedPanchangamMapping(): array
{
    return [
        'city_slug' => 'City', 'date' => 'Date', 'convention' => 'Convention', 'timezone' => 'Time Zone',
        'tithi' => 'Tithi', 'nakshatra' => 'Nakshatra', 'yoga' => 'Yoga', 'karana' => 'Karana',
        'source' => 'Almanac', 'source_rights' => 'Rights', 'notes' => null,
    ];
}

test('mismatched headers require a mapping step with auto-matched suggestions before validation', function () {
    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => renamedPanchangamCsv()])
        ->assertSessionHasNoErrors();

    $import = DataImport::query()->sole();
    expect($import->status)->toBe('mapping')
        ->and($import->row_count)->toBe(2)
        ->and($import->valid_count)->toBe(0)
        ->and($import->rows)->toBeNull()
        ->and($import->mapping['mode'])->toBe('suggested')
        ->and($import->mapping['columns']['city_slug'])->toBe('City')
        ->and($import->mapping['columns']['timezone'])->toBe('Time Zone')
        ->and($import->mapping['columns']['source'])->toBeNull();

    $this->actingAs($this->editor)->get("/admin/imports/{$import->id}")->assertInertia(fn (Assert $page) => $page
        ->component('admin/imports/Show')
        ->where('can.map', true)
        ->where('can.submit', false)
        ->where('import.invalid_count', 0)
        ->where('mapping.headers.10', 'Editor comment')
        ->where('mapping.fields.0', ['field' => 'city_slug', 'required' => true, 'header' => 'City'])
        ->where('mapping.samples.Tithi', ['Dwadashi', 'Trayodashi']));

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/submit")->assertSessionHasErrors('domain');
});

test('a confirmed mapping validates mapped columns and the import publishes after review', function () {
    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => renamedPanchangamCsv()]);
    $import = DataImport::query()->sole();

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => confirmedPanchangamMapping()])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/admin/imports/{$import->id}");

    $import->refresh();
    expect($import->status)->toBe('staged')
        ->and($import->mapping['mode'])->toBe('confirmed')
        ->and($import->valid_count)->toBe(2)
        ->and($import->rows[0]['data']['source'])->toBe('Licensed almanac')
        ->and($import->rows[0]['data']['notes'])->toBe('');

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/submit")->assertSessionHasNoErrors();
    $this->actingAs($this->reviewer)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1])->assertSessionHasNoErrors();

    expect(PanchangamDay::count())->toBe(2)
        ->and(PanchangamDay::query()->orderBy('date')->first()->source_rights)->toBe('Permission ref 12')
        ->and($import->refresh()->status)->toBe('published');
});

test('a mapping that maps the wrong column is validated against the mapped data', function () {
    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => renamedPanchangamCsv()]);
    $import = DataImport::query()->sole();

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => [...confirmedPanchangamMapping(), 'date' => 'Editor comment']])
        ->assertSessionHasNoErrors();

    expect($import->refresh()->valid_count)->toBe(0)
        ->and(collect($import->rows[0]['errors'])->pluck('column'))->toContain('date');
});

test('incomplete, unknown or duplicate mappings are refused', function () {
    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => renamedPanchangamCsv()]);
    $import = DataImport::query()->sole();

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => [...confirmedPanchangamMapping(), 'source' => null]])
        ->assertSessionHasErrors('columns.source');

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => [...confirmedPanchangamMapping(), 'source' => 'Not a header']])
        ->assertSessionHasErrors('columns.source');

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => [...confirmedPanchangamMapping(), 'source' => 'Rights']])
        ->assertSessionHasErrors(['columns.source', 'columns.source_rights']);

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => [...confirmedPanchangamMapping(), 'surprise' => 'City']])
        ->assertSessionHasErrors('columns');

    expect($import->refresh()->status)->toBe('mapping');
});

test('files whose headers exactly match the template skip the mapping step', function () {
    $festival = Festival::create(['name' => 'Deepavali', 'slug' => 'deepavali', 'status' => 'published']);
    $csv = UploadedFile::fake()->createWithContent('festivals.csv', implode("\n", [
        'Festival_Slug,year,region,convention,starts_on,ends_on,timing_note,is_primary,source_label,source_url,source_checked_at,source_rights',
        'deepavali,2026,Andhra Pradesh,amanta,2026-11-08,,,1,Approved almanac,https://example.org/a,2026-10-01,Permission',
    ]));

    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'festival', 'file' => $csv])->assertSessionHasNoErrors();
    $import = DataImport::query()->sole();

    expect($import->status)->toBe('staged')
        ->and($import->mapping['mode'])->toBe('exact')
        ->and($import->valid_count)->toBe(1);

    $this->actingAs($this->editor)->get("/admin/imports/{$import->id}")->assertInertia(fn (Assert $page) => $page
        ->where('mapping', null)
        ->where('can.map', false));

    $this->actingAs($this->editor)->post("/admin/imports/{$import->id}/mapping", ['columns' => ['festival_slug' => 'Festival_Slug']])
        ->assertSessionHasErrors();
    expect($import->refresh()->status)->toBe('staged')->and($festival->occurrences()->count())->toBe(0);
});

test('files too small to map are refused up front and mapping imports can be discarded', function () {
    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => UploadedFile::fake()->createWithContent('x.csv', "City,Day\nhyderabad,2026-11-02\n")])
        ->assertSessionHasErrors('domain');
    expect(DataImport::count())->toBe(0);

    $this->actingAs($this->editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => renamedPanchangamCsv()]);
    $import = DataImport::query()->sole();

    $this->actingAs($this->editor)->delete("/admin/imports/{$import->id}")->assertRedirect('/admin/imports');
    expect($import->refresh()->status)->toBe('discarded');
});
