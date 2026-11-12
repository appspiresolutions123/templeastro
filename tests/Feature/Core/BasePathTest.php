<?php

use Inertia\Testing\AssertableInertia as Assert;

test('the configured deployment folder is shared with the Inertia page and shell', function () {
    config(['app.folder' => '/temple1']);
    $this->withoutVite();

    $this->get('/en')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('basePath', '/temple1'))
        ->assertSee('<meta name="app-base-path" content="/temple1">', false)
        ->assertSee('favicon.ico')
        ->assertSee('favicon.svg');
});

test('switching language preserves the deployment folder and requested page', function () {
    config(['app.folder' => '/temple1']);

    $this->post('/en/preferences', [
        'locale' => 'te',
        'return' => '/temple1/en/account/profile?section=privacy',
    ])->assertRedirect('/temple1/te/account/profile?section=privacy');
});
