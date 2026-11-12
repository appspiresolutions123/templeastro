<?php

use App\Mail\TemplateMail;
use App\Models\City;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->user = User::factory()->create(['email' => 'old@example.com']);
});

test('changing email needs a code sent to the new address and notifies the old one', function () {
    $this->actingAs($this->user)->post('/en/account/profile/email', ['new_email' => 'new@example.com'])->assertSessionHasNoErrors();

    $code = null;
    Mail::assertSent(TemplateMail::class, function (TemplateMail $mail) use (&$code) {
        preg_match('/\d{6}/', $mail->subjectLine, $matches);
        $code = $matches[0] ?? null;

        return $mail->hasTo('new@example.com');
    });

    expect($this->user->fresh()->email)->toBe('old@example.com');

    $this->post('/en/account/profile/email/verify', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($this->user->fresh()->email)->toBe('old@example.com');

    $this->post('/en/account/profile/email/verify', ['code' => $code])->assertSessionHasNoErrors();

    expect($this->user->fresh()->email)->toBe('new@example.com');
    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo('old@example.com'));
});

test('an email already used by another account cannot be claimed', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($this->user)->post('/en/account/profile/email', ['new_email' => 'taken@example.com'])->assertSessionHasErrors('new_email');

    Mail::assertNothingSent();
});

test('profile details save without touching the email', function () {
    $city = City::factory()->create();

    $this->actingAs($this->user)->put('/en/account/profile', [
        'name' => 'Ananya S',
        'phone' => '+91 98480 12345',
        'city_id' => $city->id,
        'email' => 'sneaky@example.com',
    ])->assertSessionHasNoErrors();

    $user = $this->user->fresh();

    expect($user->name)->toBe('Ananya S')
        ->and($user->city_id)->toBe($city->id)
        ->and($user->email)->toBe('old@example.com');
});

test('preferences switch language and record the separate marketing choice', function () {
    $this->actingAs($this->user)->put('/en/account/preferences', [
        'preferred_locale' => 'te',
        'city_id' => null,
        'service_notices' => false,
        'marketing_opt_in' => true,
    ])->assertRedirect('/te/account/preferences');

    $user = $this->user->fresh();

    expect($user->preferred_locale)->toBe('te')
        ->and($user->service_notices)->toBeFalse()
        ->and($user->marketing_opt_in)->toBeTrue()
        ->and(Consent::where('user_id', $user->id)->where('purpose', 'marketing')->where('granted', true)->count())->toBe(1);
});
