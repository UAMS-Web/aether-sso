<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Statamic\Auth\User as AuthUser;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\SignIn\Deactivation;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * Keeping a deactivated user out of every session: a password sign-in on the
 * Control Panel and the front end, a password reset, an account activation, a
 * remembered sign-in and a session opened before the user was deactivated.
 *
 * @command  vendor/bin/pest tests/Integration/DeactivatedSessionTest.php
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

/**
 * Save a user with a password, marked deactivated or not.
 *
 * @param  bool  $deactivated  Whether to mark the user deactivated.
 * @return AuthUser The saved user.
 */
function deactivatedTestUser(bool $deactivated = true): AuthUser
{
    // Make a user of the repository's own class
    $user = User::make();
    if (! $user instanceof AuthUser) {
        throw new LogicException('The user repository made a user that is not a Statamic user.');
    }

    // Give it an email and a password, a Control Panel login, and the mark when asked
    $user->email('pat@example.test');
    $user->password('correct-horse-battery');
    $user->makeSuper();
    if ($deactivated) {
        $user->set(SignInService::DEACTIVATED_KEY, '2026-12-25T00:00:00+00:00');
    }

    $user->save();

    return $user;
}

/**
 * The application's web guard, as a session guard.
 *
 * @return SessionGuard The guard.
 */
function deactivatedTestGuard(): SessionGuard
{
    return Auth::guard('web');
}

/**
 * The password broker Statamic names for resets or activations.
 *
 * @param  string  $purpose  `resets` or `activations`.
 * @return PasswordBroker The broker.
 */
function deactivatedTestBroker(string $purpose): PasswordBroker
{
    $name = config("statamic.users.passwords.{$purpose}");
    $broker = Password::broker(is_string($name) ? $name : null);
    if (! $broker instanceof PasswordBroker) {
        throw new LogicException("The password broker is not Laravel's own.");
    }

    return $broker;
}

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

it('refuses a deactivated user a front-end password sign-in', function (): void {
    deactivatedTestUser();

    $this->post(route('statamic.login'), ['email' => 'pat@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);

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

it('refuses a new sign-in through the guard and leaves no session behind', function (): void {
    $user = deactivatedTestUser();
    $guard = deactivatedTestGuard();

    expect(fn () => $guard->login($user))->toThrow(ValidationException::class, trans('auth.failed'));

    // Read the session before the guard, whose next load would log the user out again
    expect(session()->has($guard->getName()))->toBeFalse()
        ->and($guard->check())->toBeFalse();
});

it('ends a session opened before the user was deactivated, the next time the guard loads the user', function (): void {
    $user = deactivatedTestUser(false);
    $guard = deactivatedTestGuard();
    $guard->login($user);

    expect(session()->get($guard->getName()))->toBe($user->getAuthIdentifier());

    // Deactivate the user, then load them as the next request would
    $user->set(SignInService::DEACTIVATED_KEY, '2026-12-25T00:00:00+00:00');
    $user->save();
    Stache::clear();
    Auth::forgetGuards();

    $next = deactivatedTestGuard();
    expect($next->user())->toBeNull()
        ->and($next->check())->toBeFalse()
        ->and(session()->has($next->getName()))->toBeFalse();
});

it('ends a remembered sign-in without refusing the request', function (): void {
    $user = deactivatedTestUser(false);
    $guard = deactivatedTestGuard();
    $guard->login($user, true);

    $recaller = Cookie::queued($guard->getRecallerName());
    expect($recaller)->not->toBeNull();

    // Deactivate the user, then arrive with only the remember cookie
    $user->set(SignInService::DEACTIVATED_KEY, '2026-12-25T00:00:00+00:00');
    $user->save();
    Stache::clear();
    session()->flush();
    Auth::forgetGuards();
    request()->cookies->set($guard->getRecallerName(), $recaller?->getValue());

    $next = deactivatedTestGuard();
    expect($next->user())->toBeNull()
        ->and(session()->has($next->getName()))->toBeFalse();
});

it('signs a user in again once the mark is cleared', function (): void {
    $user = deactivatedTestUser();
    $user->set(SignInService::DEACTIVATED_KEY, null);
    $user->save();

    $guard = deactivatedTestGuard();
    $guard->login($user);

    expect($guard->user())->toBe($user);
});

it('still reactivates a deactivated user through single sign-on when reactivation is on', function (): void {
    config(['aether-sso.allow_reactivation' => true]);
    $user = deactivatedTestUser();
    $user->set(UserMatcher::OBJECT_ID_KEY, 'oid-pat');
    $user->save();

    $signedIn = app(SignInService::class)->signIn(new Identity('oid-pat', null, null, 'pat@example.test', 'Pat', 'Doe', 'Pat Doe'), 'web');

    expect(deactivatedTestGuard()->user())->toBe($signedIn)
        ->and($signedIn->get(SignInService::DEACTIVATED_KEY))->toBeNull();
});

it('leaves alone a guard that keeps no session', function (): void {
    $user = deactivatedTestUser();
    Auth::viaRequest('aether-sso-test', static fn (): null => null);
    config(['auth.guards.aether-sso-test' => ['driver' => 'aether-sso-test', 'provider' => 'users']]);

    Event::dispatch(new Login('aether-sso-test', $user, false));

    expect(Auth::guard('aether-sso-test')->check())->toBeFalse();
});

it('never counts anything but a Statamic user as deactivated', function (mixed $user): void {
    expect(Deactivation::marks($user))->toBeFalse();
})->with([
    'nothing' => [null],
    'an object' => [new stdClass],
]);
