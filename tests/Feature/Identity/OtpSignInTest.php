<?php

use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
});

/**
 * Store a known code for the email, as LoginCodeService would after emailing it.
 */
function knownCode(string $email, string $code = '246810'): LoginCode
{
    return LoginCode::create([
        'email' => $email,
        'code_hash' => Hash::make($code),
        'expires_at' => now()->addMinutes(10),
    ]);
}

test('requesting a code emails it and continues to verification without the code in the URL', function () {
    $this->post('/en/sign-in', ['email' => 'Devotee@Example.com'])
        ->assertRedirect('/en/verify')
        ->assertSessionHas('identity.email', 'devotee@example.com');

    expect(LoginCode::where('email', 'devotee@example.com')->count())->toBe(1);
    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo('devotee@example.com'));
});

test('responses are identical whether or not an account exists', function () {
    User::factory()->create(['email' => 'known@example.com']);

    $known = $this->post('/en/sign-in', ['email' => 'known@example.com']);
    $this->flushSession();
    $unknown = $this->post('/en/sign-in', ['email' => 'nobody@example.com']);

    expect($known->status())->toBe($unknown->status())
        ->and($known->headers->get('Location'))->toBe($unknown->headers->get('Location'));

    $this->get('/en/verify')->assertOk()->assertDontSee('nobody@example.com');
});

test('a correct code signs the devotee in, regenerates the session and returns to the safe path', function () {
    $user = User::factory()->create(['email' => 'ananya@example.com']);
    knownCode('ananya@example.com');

    $this->get('/en/sign-in?return=/en/account/bookings')->assertOk();
    $this->withSession(['identity.email' => 'ananya@example.com', 'identity.sent_at' => now()->getTimestamp()])
        ->post('/en/verify', ['code' => '246810'])
        ->assertRedirect('/en/account/bookings');

    $this->assertAuthenticatedAs($user);
});

test('a first-time email creates the account on verification', function () {
    knownCode('newcomer@example.com');

    $this->withSession(['identity.email' => 'newcomer@example.com'])
        ->post('/en/verify', ['code' => '246810'])
        ->assertRedirect(route('account.dashboard', ['locale' => 'en']));

    $user = User::where('email', 'newcomer@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->terms_accepted_at)->toBeNull();
});

test('wrong codes count down and lock the code after the attempt limit', function () {
    knownCode('ravi@example.com');
    $session = ['identity.email' => 'ravi@example.com'];

    $this->withSession($session)->post('/en/verify', ['code' => '111111'])
        ->assertSessionHasErrors(['code' => 'That code is not correct. 4 attempts left.']);

    foreach (range(1, 4) as $ignored) {
        $this->withSession($session)->post('/en/verify', ['code' => '111111']);
    }

    $this->withSession($session)->post('/en/verify', ['code' => '246810'])
        ->assertSessionHasErrors(['code' => 'Too many incorrect attempts. Request a new code.']);

    $this->assertGuest();
});

test('an expired code is refused', function () {
    knownCode('late@example.com');
    $this->travel(11)->minutes();

    $this->withSession(['identity.email' => 'late@example.com'])
        ->post('/en/verify', ['code' => '246810'])
        ->assertSessionHasErrors(['code' => 'This code has expired. Request a new one.']);

    $this->assertGuest();
});

test('repeated code requests are rate limited with a retry time', function () {
    foreach (range(1, 3) as $ignored) {
        $this->post('/en/sign-in', ['email' => 'busy@example.com'])->assertRedirect('/en/verify');
    }

    $this->post('/en/sign-in', ['email' => 'busy@example.com'])
        ->assertSessionHasErrors('email')
        ->assertSessionHas('identity.retry_after');

    expect(LoginCode::where('email', 'busy@example.com')->count())->toBe(3);
});

test('resend waits for the countdown before issuing another code', function () {
    $this->withSession(['identity.email' => 'wait@example.com', 'identity.sent_at' => now()->getTimestamp()])
        ->post('/en/verify/resend')
        ->assertSessionHasErrors('resend');

    $this->withSession(['identity.email' => 'wait@example.com', 'identity.sent_at' => now()->subMinute()->getTimestamp()])
        ->post('/en/verify/resend')
        ->assertSessionHasNoErrors();

    expect(LoginCode::where('email', 'wait@example.com')->count())->toBe(1);
});

test('the verify page needs an email in progress', function () {
    $this->get('/en/verify')->assertRedirect('/en/sign-in');
});

test('return paths must stay on this site', function (string $return) {
    $this->get('/en/sign-in?return='.urlencode($return))->assertOk()->assertSessionMissing('identity.return');

    knownCode('safe@example.com');

    $this->withSession(['identity.email' => 'safe@example.com'])
        ->post('/en/verify', ['code' => '246810'])
        ->assertRedirect(route('account.dashboard', ['locale' => 'en']));
})->with([
    'protocol relative' => '//evil.example/steal',
    'absolute' => 'https://evil.example/account',
    'backslash' => '/\\evil.example',
    'javascript' => 'javascript:alert(1)',
    'admin area' => '/admin/users',
]);

test('staff accounts never receive a devotee code and cannot sign in through OTP', function () {
    User::factory()->staff(Role::SupportAgent)->create(['email' => 'support@example.com']);

    $this->post('/en/sign-in', ['email' => 'support@example.com'])->assertRedirect('/en/verify');

    expect(LoginCode::where('email', 'support@example.com')->exists())->toBeFalse();
    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo('support@example.com') && str_contains($mail->bodyText, '/admin/login'));

    knownCode('support@example.com');

    $this->withSession(['identity.email' => 'support@example.com'])
        ->post('/en/verify', ['code' => '246810'])
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('suspended accounts cannot sign in', function () {
    User::factory()->suspended()->create(['email' => 'blocked@example.com']);
    knownCode('blocked@example.com');

    $this->withSession(['identity.email' => 'blocked@example.com'])
        ->post('/en/verify', ['code' => '246810'])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('guests opening a private page are sent to sign in with a safe return path', function () {
    $this->get('/te/account/bookings')->assertRedirect('/te/sign-in?return=%2Fte%2Faccount%2Fbookings');
});

test('signing out ends the session and returns home', function () {
    $this->actingAs(User::factory()->create())
        ->post('/en/sign-out')
        ->assertRedirect('/en');

    $this->assertGuest();
});
