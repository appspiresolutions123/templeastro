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
    $this->city = City::factory()->create(['slug' => 'hyderabad', 'timezone' => 'Asia/Kolkata', 'is_panchangam_supported' => true]);
});

function panchangamCsv(array $rows): UploadedFile
{
    $header = 'city_slug,date,convention,timezone,weekday,sunrise,sunset,tithi,tithi_ends_at,nakshatra,nakshatra_ends_at,yoga,karana,rahu_kalam,source,source_rights';

    return UploadedFile::fake()->createWithContent('panchangam.csv', $header."\n".implode("\n", $rows)."\n");
}

function validPanchangamRow(string $date = '2026-11-02', string $extra = ''): string
{
    return "hyderabad,{$date},amanta,Asia/Kolkata,,06:14,17:41,Dwadashi,{$date} 22:41,Purva Phalguni,".date('Y-m-d', strtotime($date.' +1 day'))." 03:05,Indra,Kaulava,07:39-09:05,Licensed almanac,Permission ref 12{$extra}";
}

test('invalid rows are blocked and valid rows publish only after a different reviewer approves', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => panchangamCsv([
        validPanchangamRow('2026-11-02'),
        'hyderabad,02/11/2026,amanta,Asia/Kolkata,,06:14,17:41,Dwadashi,,Purva Phalguni,,Indra,Kaulava,,Licensed almanac,Permission',
        'atlantis,2026-11-03,amanta,Mars/Base,,6am,17:41,Trayodashi,2026-11-03 25:00,Uttara,,Vaidhriti,Taitila,,,',
    ])])->assertSessionHasNoErrors();

    $import = DataImport::query()->sole();
    expect($import->status)->toBe('staged')->and($import->row_count)->toBe(3)->and($import->valid_count)->toBe(1);

    $errors = collect($import->rows[2]['errors'])->pluck('column');
    expect($errors)->toContain('city_slug', 'timezone', 'sunrise', 'tithi_ends_at', 'source', 'source_rights');

    $this->actingAs($editor)->get("/admin/imports/{$import->id}/errors")->assertOk()->assertSee('Use the YYYY-MM-DD date format.');

    $this->actingAs($editor)->post("/admin/imports/{$import->id}/submit")->assertSessionHasNoErrors();
    expect(PanchangamDay::count())->toBe(0);

    $this->actingAs($editor)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1])->assertForbidden();

    $this->actingAs($reviewer)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1])->assertSessionHasNoErrors();

    $day = PanchangamDay::query()->sole();
    expect($import->refresh()->status)->toBe('published')
        ->and($day->date->toDateString())->toBe('2026-11-02')
        ->and($day->weekday)->toBe('Monday')
        ->and($day->tithi)->toBe(['name' => 'Dwadashi', 'ends_at' => '2026-11-02T22:41:00+05:30'])
        ->and($day->windows[0])->toBe(['kind' => 'inauspicious', 'name' => 'Rahu kalam', 'starts' => '07:39:00', 'ends' => '09:05:00'])
        ->and($day->reviewed_by)->toBe($reviewer->id)
        ->and($day->status)->toBe('published');
});

test('a reviewer who uploaded the import cannot publish it', function () {
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $this->actingAs($reviewer)->post('/admin/imports', ['type' => 'panchangam', 'file' => panchangamCsv([validPanchangamRow()])]);
    $import = DataImport::query()->sole();
    $this->actingAs($reviewer)->post("/admin/imports/{$import->id}/submit");

    $this->actingAs($reviewer)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1])->assertSessionHasErrors('domain');
    expect(PanchangamDay::count())->toBe(0)->and($import->refresh()->status)->toBe('in_review');
});

test('duplicate keys are detected within the file and against pending imports', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => panchangamCsv([validPanchangamRow('2026-11-02'), validPanchangamRow('2026-11-02')])]);
    $first = DataImport::query()->sole();
    expect($first->valid_count)->toBe(1)
        ->and($first->rows[1]['errors'][0]['message'])->toContain('Duplicate key in this file');

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => panchangamCsv([validPanchangamRow('2026-11-02')])]);
    $second = DataImport::query()->latest('id')->first();
    expect($second->valid_count)->toBe(0)
        ->and($second->rows[0]['errors'][0]['message'])->toContain("pending import (#{$first->id})");

    $this->actingAs($editor)->post("/admin/imports/{$second->id}/submit")->assertSessionHasErrors('domain');
});

test('an existing day becomes a new version only when the reviewer publishes', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $existing = PanchangamDay::create([
        'city_id' => $this->city->id, 'date' => '2026-11-02', 'convention' => 'amanta', 'weekday' => 'Monday',
        'tithi' => ['name' => 'Ekadashi'], 'nakshatra' => ['name' => 'Magha'], 'yoga' => ['name' => 'Brahma'], 'karana' => ['name' => 'Bava'],
        'source' => 'Old source', 'version' => 1, 'status' => 'published',
    ]);

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => panchangamCsv([validPanchangamRow('2026-11-02')])]);
    $import = DataImport::query()->sole();

    $this->actingAs($editor)->get("/admin/imports/{$import->id}")
        ->assertInertia(fn (Assert $page) => $page->component('admin/imports/Show')->where('rows.0.action', 'new_version'));

    $this->actingAs($editor)->post("/admin/imports/{$import->id}/submit");
    expect($existing->refresh()->version)->toBe(1)->and($existing->tithi['name'])->toBe('Ekadashi');

    $this->actingAs($reviewer)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1]);

    expect($existing->refresh()->version)->toBe(2)
        ->and($existing->tithi['name'])->toBe('Dwadashi')
        ->and(PanchangamDay::count())->toBe(1);
});

test('festival rows are validated against rollover and create reviewed occurrences', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $reviewer = User::factory()->staff(Role::ContentReviewer)->create();
    $festival = Festival::create(['name' => 'Deepavali', 'slug' => 'deepavali', 'status' => 'published']);
    $header = 'festival_slug,year,region,convention,starts_on,ends_on,timing_note,is_primary,source_label,source_url,source_checked_at,source_rights';
    $csv = UploadedFile::fake()->createWithContent('festivals.csv', implode("\n", [
        $header,
        'deepavali,2026,Andhra Pradesh,amanta,2026-11-08,,,1,Approved almanac,https://example.org/a,2026-10-01,Permission',
        'deepavali,2027,Andhra Pradesh,amanta,2026-11-08,,,1,Approved almanac,https://example.org/a,,Permission',
        'unknown-fest,2026,Telangana,,2026-11-08,,,1,,,,',
    ]));

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'festival', 'file' => $csv])->assertSessionHasNoErrors();
    $import = DataImport::query()->sole();

    expect($import->valid_count)->toBe(1)
        ->and(collect($import->rows[1]['errors'])->pluck('column'))->toContain('starts_on')
        ->and(collect($import->rows[2]['errors'])->pluck('column'))->toContain('festival_slug', 'source_label', 'source_url', 'source_rights');

    $this->actingAs($editor)->post("/admin/imports/{$import->id}/submit");
    $this->actingAs($reviewer)->post("/admin/imports/{$import->id}/publish", ['confirm_source' => 1])->assertSessionHasNoErrors();

    $occurrence = $festival->occurrences()->sole();
    expect($occurrence->year)->toBe(2026)
        ->and($occurrence->status)->toBe('published')
        ->and($occurrence->reviewed_by)->toBe($reviewer->id)
        ->and($occurrence->sources[0]['label'])->toBe('Approved almanac');
});

test('files with missing columns are refused with guidance and templates download', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();

    $this->actingAs($editor)->post('/admin/imports', ['type' => 'panchangam', 'file' => UploadedFile::fake()->createWithContent('x.csv', "city_slug,date\nhyderabad,2026-11-02\n")])
        ->assertSessionHasErrors('domain');
    expect(DataImport::count())->toBe(0);

    $this->actingAs($editor)->get('/admin/imports/templates/panchangam')
        ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->assertSee('city_slug,date,convention');
});
