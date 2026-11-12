<?php

use App\Enums\ScanStatus;
use App\Models\MediaAsset;
use App\Models\Provider;
use App\Models\Service;
use App\Models\Temple;
use App\Models\User;
use Database\Seeders\MediaSeeder;
use Illuminate\Support\Facades\Storage;

test('the media seeder imports the licensed stock photos once and illustrates only published services', function () {
    Storage::fake('public');
    $editor = User::factory()->create(['email' => 'editor@templeastro.test']);
    $stockCount = count(glob(public_path('images/stock/*.webp')));

    $homam = Service::factory()->create(['slug' => 'ganapathi-homam', 'image_path' => null]);
    $reading = Service::factory()->create(['slug' => 'life-reading', 'domain' => 'astrology', 'image_path' => null]);
    $custom = Service::factory()->create(['slug' => 'navagraha-homam', 'image_path' => 'storage/media/9/own.webp']);
    $draft = Service::factory()->create(['slug' => 'lakshmi-puja', 'status' => 'draft', 'image_path' => null]);
    $provider = Provider::factory()->create(['photo_path' => null]);
    $temple = Temple::factory()->create(['image_path' => null]);

    $this->seed(MediaSeeder::class);
    $this->seed(MediaSeeder::class);

    $asset = MediaAsset::where('path', 'media/stock/ganesha.webp')->sole();

    expect($stockCount)->toBeGreaterThan(20)
        ->and(MediaAsset::count())->toBe($stockCount)
        ->and(MediaAsset::where('scan_status', '!=', ScanStatus::Clean->value)->count())->toBe(0)
        ->and(MediaAsset::whereNull('alt_text')->count())->toBe(0)
        ->and($asset->license)->toBe('Unsplash License')
        ->and($asset->rights_holder)->toBe('Unsplash contributor')
        ->and($asset->credit)->toContain('@maheshmv96')
        ->and($asset->uploaded_by)->toBe($editor->id)
        ->and(Storage::disk('public')->exists('media/stock/ganesha.webp'))->toBeTrue()
        ->and($homam->refresh()->image_path)->toBe('storage/media/stock/ganesha.webp')
        ->and($reading->refresh()->image_path)->toBe('storage/media/stock/night-sky.webp')
        ->and($custom->refresh()->image_path)->toBe('storage/media/9/own.webp')
        ->and($draft->refresh()->image_path)->toBeNull()
        ->and($provider->refresh()->photo_path)->toBeNull()
        ->and($temple->refresh()->image_path)->toBeNull();
});
