<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\SignIn\RefusePasswordForms;

/**
 * Restricting password sign-in with `local_login`: the Control Panel and
 * front-end password forms, a password reset and an account activation, and
 * what a refusal tells someone who guessed a password.
 *
 * @command  vendor/bin/pest tests/Integration/LocalSignInTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory, so parallel workers share nothing
    $this->usersDirectory = sys_get_temp_dir().'/aether-sso-local-'.uniqid('', true);
    File::ensureDirectoryExists($this->usersDirectory);
    config(['statamic.stache.stores.users.directory' => $this->usersDirectory]);
    $store = Stache::store('users');
    if ($store instanceof Store) {
        $store->directory($this->usersDirectory);
    }
    Stache::clear();

    // Authenticate through Statamic's user provider, as a site does, with single sign-on on
    config(['auth.providers.users.driver' => 'statamic']);
    Auth::forgetGuards();
    ssoEnableSignIn();

    // Hash passwords cheaply, since every test saves users and checks their passwords
    config(['hashing.bcrypt.rounds' => 4]);
    app('hash')->forgetDrivers();
});

afterEach(function (): void {
    // Remove this test's users
    File::deleteDirectory($this->usersDirectory);
});

it('lets a super user sign in with a password and refuses everyone else, when only super users may', function (): void {
    config(['aether-sso.local_login' => 'super']);
    localSignInUser('editor@example.test');
    localSignInUser('admin@example.test', super: true);

    $this->post(route('statamic.cp.login'), ['email' => 'editor@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    $this->assertGuest('web');

    $this->post(route('statamic.cp.login'), ['email' => 'admin@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated('web');
});

it('refuses a right password exactly as it refuses a wrong one, so a refusal confirms no password', function (string $route): void {
    config(['aether-sso.local_login' => 'super']);
    localSignInUser('editor@example.test');

    // A wrong password, then the right one, from the same page
    $wrong = $this->from('/sign-in')->post(route($route), ['email' => 'editor@example.test', 'password' => 'wrong-horse-battery']);
    $wrongErrors = ssoSessionErrors();
    session()->forget('errors');
    $right = $this->from('/sign-in')->post(route($route), ['email' => 'editor@example.test', 'password' => 'correct-horse-battery']);
    $rightErrors = ssoSessionErrors();

    // Expect the same answer to both, and no session
    expect($wrongErrors)->not->toBeEmpty()
        ->and($rightErrors)->toBe($wrongErrors)
        ->and($right->headers->get('Location'))->toBe($wrong->headers->get('Location'));
    $this->assertGuest('web');
})->with([
    'the Control Panel' => ['statamic.cp.login'],
    'the front end' => ['statamic.login'],
]);

it('refuses every password sign-in before reading the password, pointing to single sign-on, when nobody may', function (string $route, string $password): void {
    config(['aether-sso.local_login' => 'nobody']);
    localSignInUser('admin@example.test', super: true);

    $this->post(route($route), ['email' => 'admin@example.test', 'password' => $password])
        ->assertSessionHasErrors(['email' => 'This site signs you in through single sign-on, not a password. Sign in at http://localhost/sso/login']);
    $this->assertGuest('web');
})->with([
    'the Control Panel, right password' => ['statamic.cp.login', 'correct-horse-battery'],
    'the Control Panel, wrong password' => ['statamic.cp.login', 'wrong-horse-battery'],
    'the front end, right password' => ['statamic.login', 'correct-horse-battery'],
    'the front end, an unknown person' => ['statamic.login', 'any-horse-battery'],
]);

it('refuses a password reset and an account activation before changing the password, when nobody may', function (string $broker, string $route): void {
    config(['aether-sso.local_login' => 'nobody']);
    $user = localSignInUser('admin@example.test', super: true);

    $this->post(route($route), [
        'token' => localSignInBroker($broker)->createToken($user),
        'email' => 'admin@example.test',
        'password' => 'another-horse-battery',
        'password_confirmation' => 'another-horse-battery',
    ])->assertSessionHasErrors(['email' => RefusePasswordForms::message()]);

    // Expect no session, and the old password still in place
    $this->assertGuest('web');
    Stache::clear();
    expect(Hash::check('correct-horse-battery', (string) localSignInFind('admin@example.test')->password()))->toBeTrue();
})->with([
    'password reset' => ['resets', 'statamic.password.reset.action'],
    'account activation' => ['activations', 'statamic.account.activate.action'],
    'Control Panel password reset' => ['resets', 'statamic.cp.password.reset.action'],
]);

it('does not sign a user in through a password reset or an account activation, when only super users may', function (string $broker, string $route): void {
    config(['aether-sso.local_login' => 'super']);
    $user = localSignInUser('editor@example.test');

    $this->post(route($route), [
        'token' => localSignInBroker($broker)->createToken($user),
        'email' => 'editor@example.test',
        'password' => 'another-horse-battery',
        'password_confirmation' => 'another-horse-battery',
    ]);

    $this->assertGuest('web');
})->with([
    'password reset' => ['resets', 'statamic.password.reset.action'],
    'account activation' => ['activations', 'statamic.account.activate.action'],
]);

it('leaves password sign-in as Statamic has it for everyone, and while single sign-on is off', function (array $settings): void {
    /** @var array<string, mixed> $settings */
    config($settings);
    localSignInUser('editor@example.test');

    $this->post(route('statamic.cp.login'), ['email' => 'editor@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated('web');
})->with([
    'everyone' => [['aether-sso.local_login' => 'everyone']],
    'nobody, with single sign-on off' => [['aether-sso.local_login' => 'nobody', 'aether-sso.enabled' => false]],
]);
