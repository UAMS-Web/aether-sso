<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\SignIn\Deactivation;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * Keeping a deactivated user out of every session: a new sign-in through the
 * guard, a remembered sign-in and a session opened before the user was
 * deactivated. The helpers are in `tests/Pest.php`, shared with
 * `DeactivatedPasswordSignInTest`.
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
