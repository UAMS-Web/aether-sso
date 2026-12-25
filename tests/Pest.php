<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Statamic\Auth\User as AuthUser;
use Statamic\Facades\Antlers;
use Statamic\Facades\User;
use UAMSWeb\Aether\Sso\SignIn\SignInService;
use UAMSWeb\Aether\Sso\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

/**
 * Turn single sign-on on, and register the add-on's routes as its boot does
 * when it is on, without booting the application again.
 *
 * The add-on registers its routes only when `enabled` is on at boot, and a test
 * boots with it off; `ControlPanelSignInTest` boots once with it on to show the
 * boot does the same.
 */
function ssoEnableSignIn(): void
{
    // Turn single sign-on on, and name the provider so assertions can find it
    config(['aether-sso.enabled' => true, 'aether-sso.provider_label' => 'Test Provider']);

    // Load the routes file into the web group, as Statamic loads an add-on's
    Route::middleware('web')->group(__DIR__.'/../routes/web.php');
    Route::getRoutes()->refreshNameLookups();
}

/**
 * Render a template through Antlers, as a site's own template, which may call
 * tags; Antlers refuses tags in untrusted content such as an entry's fields.
 *
 * @param  string  $template  The template.
 * @return string The rendered HTML.
 */
function ssoRenderTemplate(string $template): string
{
    return (string) Antlers::parse($template, [], true);
}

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

/**
 * Save a user with a password, as a super user when asked.
 *
 * @param  string  $email  The user's email address.
 * @param  bool  $super  Whether the user is a super user.
 * @return AuthUser The saved user.
 */
function localSignInUser(string $email, bool $super = false): AuthUser
{
    // Make a user of the repository's own class
    $user = User::make();
    if (! $user instanceof AuthUser) {
        throw new LogicException('The user repository made a user that is not a Statamic user.');
    }

    // Give it an email and a password, a Control Panel login, and super when asked
    $user->email($email);
    $user->password('correct-horse-battery');
    $user->set('roles', []);
    if ($super) {
        $user->makeSuper();
    }

    $user->save();

    return $user;
}

/**
 * Find a saved user by email.
 *
 * @param  string  $email  The user's email address.
 * @return AuthUser The user.
 */
function localSignInFind(string $email): AuthUser
{
    $user = User::findByEmail($email);
    if (! $user instanceof AuthUser) {
        throw new LogicException("No Statamic user has the email {$email}.");
    }

    return $user;
}

/**
 * The password broker Statamic uses for a purpose.
 *
 * @param  string  $purpose  `resets` or `activations`.
 * @return PasswordBroker The broker.
 */
function localSignInBroker(string $purpose): PasswordBroker
{
    return deactivatedTestBroker($purpose);
}

/**
 * The validation errors the last request flashed, as the default bag holds them.
 *
 * @return array<mixed> The messages by field; empty when none were flashed.
 */
function ssoSessionErrors(): array
{
    $errors = session('errors');

    return $errors instanceof ViewErrorBag ? $errors->getBag('default')->toArray() : [];
}
