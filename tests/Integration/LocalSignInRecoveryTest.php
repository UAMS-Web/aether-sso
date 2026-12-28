<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\SignIn\LocalLogin;
use UAMSWeb\Aether\Sso\SignIn\LocalSignInPolicy;
use UAMSWeb\Aether\Sso\SignIn\RefusePasswordForms;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * The ways around the `local_login` restriction that are meant to work, and
 * the ones that are not: single sign-on itself, a host's policy naming a user,
 * the recovery command, and a sign-in that uses no password at all.
 *
 * @command  vendor/bin/pest tests/Integration/LocalSignInRecoveryTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory, so parallel workers share nothing
    $this->usersDirectory = sys_get_temp_dir().'/aether-sso-local-recovery-'.uniqid('', true);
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

it('still signs a person in through single sign-on when nobody may use a password', function (): void {
    config(['aether-sso.local_login' => 'nobody']);
    $user = localSignInUser('pat@example.test');
    $user->set(UserMatcher::OBJECT_ID_KEY, 'oid-pat');
    $user->save();

    $signedIn = app(SignInService::class)->signIn(new Identity('oid-pat', null, null, 'pat@example.test', 'Pat', 'Doe', 'Pat Doe'), 'web');

    expect(Auth::guard('web')->user())->toBe($signedIn);
});

it('refuses a later login in the same request once single sign-on has finished its own', function (): void {
    config(['aether-sso.local_login' => 'super']);
    $user = localSignInUser('pat@example.test');
    $user->set(UserMatcher::OBJECT_ID_KEY, 'oid-pat');
    $user->save();

    app(SignInService::class)->signIn(new Identity('oid-pat', null, null, 'pat@example.test', 'Pat', 'Doe', 'Pat Doe'), 'web');

    // The single sign-on mark ends with its login, so another login is asked about as usual, and leaves no one signed in
    Auth::guard('web')->login(localSignInUser('editor@example.test'));

    Auth::forgetGuards();
    expect(Auth::guard('web')->user())->toBeNull();
});

it('leaves alone a login of anything but a Statamic user, and a guard that keeps no session', function (): void {
    config(['aether-sso.local_login' => 'nobody']);
    Auth::viaRequest('aether-sso-local-test', static fn (): null => null);
    config(['auth.guards.aether-sso-local-test' => ['driver' => 'aether-sso-local-test', 'provider' => 'users']]);

    // Neither announcement is refused
    Event::dispatch(new Login('web', new GenericUser(['id' => 1]), false));
    Event::dispatch(new Login('aether-sso-local-test', localSignInUser('editor@example.test'), false));

    expect(Auth::guard('aether-sso-local-test')->check())->toBeFalse();
});

it('passes a request with no route, or no email, through the password-form check as it should', function (): void {
    config(['aether-sso.local_login' => 'nobody']);

    // A request the router never matched goes on untouched
    $response = app(RefusePasswordForms::class)->handle(Request::create('/anything', 'POST'), static fn (): Response => response('form'));
    expect($response->getContent())->toBe('form');

    // A password form posted with no email is refused, not looked up
    $this->post(route('statamic.cp.login'), ['password' => 'correct-horse-battery'])
        ->assertSessionHasErrors(['email' => RefusePasswordForms::message()]);
});

it('refuses a sign-in that uses no password, such as a passkey or OAuth, through the guard', function (): void {
    config(['aether-sso.local_login' => 'super']);
    $user = localSignInUser('editor@example.test');

    // Log in as Statamic's passkey and OAuth sign-ins do, straight through the guard
    expect(fn () => Auth::guard('web')->login($user))->toThrow(ValidationException::class);

    Auth::forgetGuards();
    expect(Auth::guard('web')->user())->toBeNull();
});

it('ends a remembered sign-in from before the setting changed, without refusing the request', function (): void {
    $user = localSignInUser('editor@example.test');
    $guard = Auth::guard('web');
    $guard->login($user, true);

    $recaller = Cookie::queued($guard->getRecallerName());
    expect($recaller)->not->toBeNull();

    // Restrict password sign-in, then arrive with only the remember cookie
    config(['aether-sso.local_login' => 'super']);
    session()->flush();
    Auth::forgetGuards();
    request()->cookies->set($guard->getRecallerName(), $recaller?->getValue());

    expect(Auth::guard('web')->user())->toBeNull();
});

it("lets through a user the host's policy names", function (): void {
    // Name one user, as a host's own policy would
    app()->instance(LocalSignInPolicy::class, new class implements LocalSignInPolicy
    {
        public function allows(UserContract $user, LocalLogin $setting): bool
        {
            return $user->email() === 'break-glass@example.test';
        }
    });
    config(['aether-sso.local_login' => 'nobody']);
    localSignInUser('break-glass@example.test');
    localSignInUser('editor@example.test');

    $this->post(route('statamic.cp.login'), ['email' => 'editor@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasErrors('email');
    $this->assertGuest('web');

    $this->post(route('statamic.cp.login'), ['email' => 'break-glass@example.test', 'password' => 'correct-horse-battery'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticated('web');
});

it('reports who can still sign in with a password', function (array $settings, string $email, int $status, string $output): void {
    /** @var array<string, mixed> $settings */
    config($settings);
    localSignInUser('editor@example.test');
    localSignInUser('admin@example.test', super: true);

    $command = $this->artisan('aether-sso:local-login', ['email' => $email]);
    if (! $command instanceof PendingCommand) {
        throw new LogicException('The test case runs commands without mocking their output.');
    }

    $command->expectsOutputToContain($output)
        ->assertExitCode($status);
})->with([
    'a super user, when only super users may' => [['aether-sso.local_login' => 'super'], 'admin@example.test', 0, 'admin@example.test can sign in with a password.'],
    'an editor, when only super users may' => [['aether-sso.local_login' => 'super'], 'editor@example.test', 1, 'editor@example.test cannot sign in with a password.'],
    'a super user, when nobody may' => [['aether-sso.local_login' => 'nobody'], 'admin@example.test', 1, 'Password sign-in allowed for: nobody'],
    'an editor, with single sign-on off' => [['aether-sso.local_login' => 'nobody', 'aether-sso.enabled' => false], 'editor@example.test', 0, 'Single sign-on: off'],
    'an unknown person' => [['aether-sso.local_login' => 'super'], 'nobody@example.test', 1, 'No user has that email address.'],
]);

it('reports a deactivated user as unable to sign in, whatever the setting', function (string $setting): void {
    // A super user, whom `everyone` and `super` would otherwise allow a password sign-in
    config(['aether-sso.local_login' => $setting]);
    deactivatedTestUser();

    $command = $this->artisan('aether-sso:local-login', ['email' => 'pat@example.test']);
    if (! $command instanceof PendingCommand) {
        throw new LogicException('The test case runs commands without mocking their output.');
    }

    $command->expectsOutputToContain('pat@example.test is deactivated and cannot sign in.')
        ->doesntExpectOutputToContain('can sign in with a password')
        ->assertExitCode(1);
})->with(['everyone', 'super', 'nobody']);
