<?php

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/Support.php';

test('partners upload images with alt text and see only their own uploads', function () {
    Storage::fake('public');
    [$user, $provider] = portalPartner(attributes: ['name' => 'Raghava Deekshitulu']);
    [$otherUser] = portalPartner();
    $png = UploadedFile::fake()->createWithContent('setup.png', "\x89PNG\r\n\x1A\n".str_repeat("\0", 64));

    $this->actingAs($user)->postJson('/partner/media', ['file' => $png])->assertUnprocessable()->assertJsonValidationErrors('alt_text');

    $response = $this->actingAs($user)
        ->postJson('/partner/media', ['file' => $png, 'alt_text' => 'Homam setup with kalasam'])
        ->assertCreated();

    $asset = MediaAsset::sole();
    expect($asset->uploaded_by)->toBe($user->id)
        ->and($asset->rights_holder)->toBe('Raghava Deekshitulu')
        ->and($asset->alt_text)->toBe('Homam setup with kalasam');
    $response->assertJsonPath('data.path', 'storage/'.$asset->path);
    Storage::disk('public')->assertExists($asset->path);

    $this->actingAs($user)->getJson('/partner/media')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($otherUser)->getJson('/partner/media')->assertOk()->assertJsonCount(0, 'data');
});

test('files that are not real images are rejected', function () {
    Storage::fake('public');
    [$user] = portalPartner();
    $fake = UploadedFile::fake()->createWithContent('photo.png', '<script>alert(1)</script>');

    $this->actingAs($user)
        ->postJson('/partner/media', ['file' => $fake, 'alt_text' => 'A photo'])
        ->assertUnprocessable();
});
