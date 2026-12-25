<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use UAMSWeb\Aether\Sso\Button\ButtonIcon;

/**
 * The sign-in route the button leads to, and the button on the Control Panel
 * login page.
 *
 * @command  vendor/bin/pest tests/Integration/ControlPanelSignInTest.php
 */
beforeEach(function (): void {
    ssoEnableSignIn();
});

it('registers the sign-in route at boot while single sign-on is on, answering 503, then 404 once it is turned off', function (): void {
    // Boot again with single sign-on on, so the route is registered where Statamic's own front-end route cannot shadow it
    $_SERVER['AETHER_SSO_ENABLED'] = $_ENV['AETHER_SSO_ENABLED'] = 'true';
    try {
        $this->refreshApplication();
    } finally {
        unset($_SERVER['AETHER_SSO_ENABLED'], $_ENV['AETHER_SSO_ENABLED']);
    }

    // Expect the boot to have registered the route, which says sign-in cannot start yet
    expect(route('aether-sso.login'))->toBe('http://localhost/sso/login');
    $this->get('/sso/login')->assertStatus(503);

    // Turn single sign-on off after the route was registered, and expect the route to refuse
    config(['aether-sso.enabled' => false]);
    $this->get('/sso/login')->assertNotFound();
});

it('shows the sign-in button on the Control Panel login page, returning to the Control Panel', function (): void {
    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('auth/Login')
        ->where('oauthEnabled', true)
        ->where('emailLoginEnabled', true)
        ->has('providers', 1)
        ->where('providers.0', [
            'name' => 'aether-sso',
            'label' => 'Test Provider',
            'icon' => ButtonIcon::MICROSOFT_SVG,
            'url' => 'http://localhost/sso/login?redirect=%2Fcp',
        ]));
});

it('shows the Control Panel button as a label alone without the Microsoft icon', function (): void {
    // Configure a custom icon, which the login page cannot draw
    config(['aether-sso.button_icon' => 'custom', 'aether-sso.button_icon_url' => '/idp.svg']);

    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('providers.0.icon', null));
});

it('leaves the Control Panel login page as Statamic draws it while single sign-on is off', function (): void {
    // Turn single sign-on off
    config(['aether-sso.enabled' => false]);

    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('oauthEnabled', false)
        ->where('emailLoginEnabled', true)
        ->where('providers', []));
});

it("keeps Statamic's own OAuth providers ahead of the sign-in button", function (): void {
    // Turn on one Statamic OAuth provider, with the route its button leads to, as Statamic registers it at boot
    config(['statamic.oauth.enabled' => true, 'statamic.oauth.providers' => ['github' => 'GitHub'], 'statamic.oauth.email_login_enabled' => false]);
    Route::get('oauth/{provider}', fn (): string => '')->name('statamic.oauth.login');
    Route::getRoutes()->refreshNameLookups();

    // Expect Statamic's provider first, as Statamic built it, then the sign-in button
    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('oauthEnabled', true)
        ->where('emailLoginEnabled', false)
        ->has('providers', 2)
        ->where('providers.0.name', 'github')
        ->where('providers.0.label', 'GitHub')
        ->where('providers.0.url', 'http://localhost/oauth/github?redirect=/cp')
        ->where('providers.1.name', 'aether-sso'));
});
