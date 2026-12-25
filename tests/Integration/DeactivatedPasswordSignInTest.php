<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * Keeping a deactivated user out by password: a password sign-in on the
 * Control Panel and the front end, a password reset and an account activation.
 * The helpers are in `tests/Pest.php`, shared with `DeactivatedSessionTest`.
 *
 * @command  vendor/bin/pest tests/Integration/DeactivatedPasswordSignInTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory, so parallel workers share nothing
    $this->usersDirectory = sys_get_temp_dir().'/aether-sso-deactivated-'.uniqid('', true);
    File::ensureDirectoryExists($this->usersDirectory);
    config(['statamic.stache.stores.users.directory' => $this->usersDirectory]);
    $store = Stache::store('users');
    if ($store instanceof Store) {
        $store->directory($this->usersDirectory);
    }
    Stache::clear();

    // Authenticate through Statamic's user provider, as a site does
    config(['auth.providers.users.driver' => 'statamic']);
    Auth::forgetGuards();
});

afterEach(function (): void {
    // Remove this test's users
    File::deleteDirectory($this->usersDirectory);
});

it('refuses a deactivated user a Control Panel password sign-in, with the message a wrong password gets', function (): void {
    deactivatedTestUser();

    $this->post(route('statamic.cp.login'), ['email' => 'pat@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);

    $this->assertGuest('web');
});

it('signs an active user in with a Control Panel password', function (): void {
    deactivatedTestUser(false);

    $this->post(route('statamic.cp.login'), ['email' => 'pat@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticated('web');
});

it('refuses a deactivated user a front-end password sign-in, with the answer a wrong password gets', function (): void {
    deactivatedTestUser();

    // A wrong password, then the right one
    $this->post(route('statamic.login'), ['email' => 'pat@example.test', 'password' => 'wrong-horse-battery']);
    $wrong = ssoSessionErrors();
    session()->forget('errors');
    $this->post(route('statamic.login'), ['email' => 'pat@example.test', 'password' => 'correct-horse-battery']);

    // Expect the same answer to both, so the refusal does not confirm the password
    expect($wrong)->not->toBeEmpty()
        ->and(ssoSessionErrors())->toBe($wrong);
    $this->assertGuest('web');
});

it('does not sign a deactivated user in through a password reset or an account activation', function (string $broker, string $route): void {
    $user = deactivatedTestUser();
    $token = deactivatedTestBroker($broker)->createToken($user);

    $this->post(route($route), [
        'token' => $token,
        'email' => 'pat@example.test',
        'password' => 'another-horse-battery',
        'password_confirmation' => 'another-horse-battery',
    ])->assertSessionHasNoErrors();
    $this->assertGuest('web');

    // The new password is set, and signing in with it is refused
    $this->post(route('statamic.cp.login'), ['email' => 'pat@example.test', 'password' => 'another-horse-battery'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);

    $this->assertGuest('web');
})->with([
    'password reset' => ['resets', 'statamic.password.reset.action'],
    'account activation' => ['activations', 'statamic.account.activate.action'],
]);

it('signs a user in again once the mark is cleared', function (): void {
    $user = deactivatedTestUser();
    $user->set(SignInService::DEACTIVATED_KEY, null);
    $user->save();

    $guard = deactivatedTestGuard();
    $guard->login($user);

    expect($guard->user())->toBe($user);
});
