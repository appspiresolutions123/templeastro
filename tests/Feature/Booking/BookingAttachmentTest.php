<?php

use App\Enums\ScanStatus;
use App\Enums\ServiceDomain;
use App\Models\Attachment;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

function vastuOnline(): Service
{
    return Service::factory()->inDomain(ServiceDomain::Vastu)->create([
        'delivery_modes' => ['online'],
        'languages' => ['English'],
        'accepts_attachments' => true,
        'lead_time_hours' => 24,
    ]);
}

function cleanPlan(string $name = 'plan.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF");
}

function uploadPlan(Service $service, UploadedFile $file): TestResponse
{
    return test()->post("/en/book/{$service->id}/attachments", ['file' => $file]);
}

test('guests must sign in before uploading', function () {
    $service = vastuOnline();

    uploadPlan($service, cleanPlan())->assertRedirect();

    expect(Attachment::count())->toBe(0);
});

test('clean plans are accepted and shown in the draft; wrong types and infected files are rejected', function () {
    $service = vastuOnline();
    $this->actingAs(User::factory()->create());

    uploadPlan($service, cleanPlan())->assertSessionHasNoErrors();
    uploadPlan($service, UploadedFile::fake()->createWithContent('notes.txt', 'just some text'));
    uploadPlan($service, UploadedFile::fake()->createWithContent('eicar.pdf', '%PDF-1.4 X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*'));

    expect(Attachment::where('scan_status', ScanStatus::Clean)->count())->toBe(1)
        ->and(Attachment::where('scan_status', ScanStatus::Rejected)->count())->toBe(2);

    $this->get("/en/book/{$service->id}/details")
        ->assertInertia(fn (Assert $page) => $page
            ->component('booking/Details')
            ->has('attachments', 3)
            ->where('attachments.0.scan_status', 'clean')
            ->where('attachments.1.scan_status', 'rejected')
            ->missing('attachments.0.path'));
});

test('oversized files are refused without creating a record', function () {
    $service = vastuOnline();
    $this->actingAs(User::factory()->create());

    uploadPlan($service, UploadedFile::fake()->create('huge.pdf', 11 * 1024, 'application/pdf'))
        ->assertSessionHasErrors('domain');

    expect(Attachment::count())->toBe(0);
});

test('no more than five files can be attached', function () {
    $service = vastuOnline();
    $this->actingAs(User::factory()->create());

    foreach (range(1, 5) as $n) {
        uploadPlan($service, cleanPlan("plan-{$n}.pdf"))->assertSessionHasNoErrors();
    }

    uploadPlan($service, cleanPlan('plan-6.pdf'))->assertSessionHasErrors('domain');

    expect(Attachment::count())->toBe(5);
});

test('only the owner can remove a draft file', function () {
    $service = vastuOnline();
    $owner = User::factory()->create();
    $this->actingAs($owner);
    uploadPlan($service, cleanPlan());
    $attachment = Attachment::sole();

    $this->actingAs(User::factory()->create())
        ->delete("/en/book/{$service->id}/attachments/{$attachment->id}")
        ->assertNotFound();

    expect($attachment->refresh()->removed_at)->toBeNull();

    $this->actingAs($owner)->delete("/en/book/{$service->id}/attachments/{$attachment->id}")->assertRedirect();

    expect($attachment->refresh()->removed_at)->not->toBeNull();
    Storage::disk('local')->assertMissing($attachment->path);
});

test('submitting links only the owner’s clean files to the booking', function () {
    $service = vastuOnline();
    $other = User::factory()->create();
    $foreign = Attachment::create([
        'user_id' => $other->id,
        'kind' => 'floor_plan',
        'disk' => 'local',
        'path' => 'attachments/x/file',
        'original_name' => 'theirs.pdf',
        'mime' => 'application/pdf',
        'size' => 10,
        'scan_status' => ScanStatus::Clean,
    ]);

    $owner = User::factory()->create();
    $this->actingAs($owner);
    uploadPlan($service, cleanPlan());
    uploadPlan($service, UploadedFile::fake()->createWithContent('bad.png', 'not really a png'));

    $this->post("/en/book/{$service->id}/details", [
        'mode' => 'online',
        'contact_name' => 'Kiran',
        'contact_phone' => '9876543210',
        'language' => 'English',
        'property_type' => 'villa',
        'broad_location' => 'Kondapur, Hyderabad',
        'goal' => 'New home review',
    ])->assertSessionHasNoErrors();
    $this->post("/en/book/{$service->id}/schedule", ['preferred_date' => Carbon::now('Asia/Kolkata')->addDays(3)->toDateString(), 'preferred_window' => 'morning']);
    $key = $this->get("/en/book/{$service->id}/review")->viewData('page')['props']['submissionKey'];

    $this->post("/en/book/{$service->id}/review", ['submission_key' => $key, 'accept_terms' => true])->assertSessionHasNoErrors();

    $booking = Booking::sole();

    expect($booking->attachments()->pluck('original_name')->all())->toBe(['plan.pdf'])
        ->and($foreign->refresh()->booking_id)->toBeNull();
});
