<?php

use App\Enums\Role;
use App\Enums\ScanStatus;
use App\Models\City;
use App\Models\MediaAsset;
use App\Models\Temple;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function pngUpload(string $name = 'gopuram.png'): UploadedFile
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    return UploadedFile::fake()->createWithContent($name, $png);
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('public');
});

test('uploads require alt text unless the image is decorative', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $rights = ['rights_holder' => 'Temple Astro', 'license' => 'Owned'];

    $this->actingAs($editor)->post('/admin/media', ['file' => pngUpload()] + $rights)->assertSessionHasErrors('alt_text');
    expect(MediaAsset::count())->toBe(0);

    $this->actingAs($editor)->post('/admin/media', ['file' => pngUpload(), 'is_decorative' => true] + $rights)->assertSessionHasNoErrors();
    $this->actingAs($editor)->post('/admin/media', ['file' => pngUpload(), 'alt_text' => 'Temple gopuram at dawn'] + $rights)->assertSessionHasNoErrors();

    expect(MediaAsset::count())->toBe(2)
        ->and(MediaAsset::query()->where('is_decorative', true)->value('alt_text'))->toBeNull();
    Storage::disk('public')->assertExists(MediaAsset::query()->latest('id')->value('path'));
});

test('files whose signature is not an image are rejected and never stored', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $fake = UploadedFile::fake()->createWithContent('photo.png', '<script>alert(1)</script>');

    $this->actingAs($editor)->post('/admin/media', ['file' => $fake, 'alt_text' => 'Photo', 'rights_holder' => 'X', 'license' => 'Y'])
        ->assertSessionHasErrors();

    expect(MediaAsset::query()->where('scan_status', ScanStatus::Clean)->count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('images in use cannot be deleted and unused ones can', function () {
    $editor = User::factory()->staff(Role::ContentEditor)->create();
    $this->actingAs($editor)->post('/admin/media', ['file' => pngUpload(), 'alt_text' => 'Gopuram', 'rights_holder' => 'X', 'license' => 'Y']);
    $asset = MediaAsset::query()->sole();

    $temple = Temple::create(['name' => 'Birla Mandir', 'slug' => 'birla-mandir', 'deity' => 'Venkateswara', 'city_id' => City::factory()->create()->id, 'image_path' => '/storage/'.$asset->path]);

    $this->actingAs($editor)->delete("/admin/media/{$asset->id}")->assertSessionHasErrors('domain');
    expect(MediaAsset::count())->toBe(1);

    $temple->update(['image_path' => null]);
    $this->actingAs($editor)->delete("/admin/media/{$asset->id}")->assertSessionHasNoErrors();
    expect(MediaAsset::count())->toBe(0);
});
