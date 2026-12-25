<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Statamic\Auth\File\User as FileUser;
use Statamic\Auth\User as AuthUser;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Events\SsoSignedIn;
use UAMSWeb\Aether\Sso\Events\SsoUserCreated;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\SignIn\SignInRefused;
use UAMSWeb\Aether\Sso\SignIn\SignInService;

/**
 * Completing a sign-in against Statamic's file user repository: creating the
 * user on a first sign-in, reusing and refreshing it later, refusing a
 * deactivated user, the host's gate, the events and the guard login.
 *
 * @command  vendor/bin/pest tests/Integration/SignInServiceTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory, so parallel workers share nothing
    $this->usersDirectory = sys_get_temp_dir().'/aether-sso-sign-in-'.uniqid('', true);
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
 * An identity as the claims reader would produce it.
 *
 * @param  string|null  $email  The identity's email.
 * @param  string|null  $displayName  The identity's display name.
 * @return Identity The identity.
 */
function signInTestIdentity(?string $email = 'pat@example.test', ?string $displayName = 'Pat Doe'): Identity
{
    return new Identity('oid-pat', null, null, $email, 'Pat', 'Doe', $displayName);
}

/**
 * Save a user, linked to the fixture identity unless told otherwise.
 *
 * @param  string  $email  The user's email.
 * @param  array<string, mixed>  $data  More data to set on the user.
 * @param  string|null  $objectId  The object identifier to link it to, or null for none.
 * @return AuthUser The saved user.
 */
function signInTestLinkedUser(string $email = 'pat@example.test', array $data = [], ?string $objectId = 'oid-pat'): AuthUser
{
    // Make a user of the repository's own class
    $user = User::make();
    if (! $user instanceof AuthUser) {
        throw new LogicException('The user repository made a user that is not a Statamic user.');
    }

    // Link it to the fixture identity and save it
    $user->email($email);
    if ($objectId !== null) {
        $user->set(UserMatcher::OBJECT_ID_KEY, $objectId);
    }
    foreach ($data as $key => $value) {
        $user->set($key, $value);
    }

    $user->save();

    return $user;
}

/**
 * The users the repository holds, read fresh, as the file driver's users.
 *
 * @return list<FileUser> Every user.
 */
function signInTestUsers(): array
{
    Stache::clear();

    return array_values(array_filter(User::all()->all(), static fn (mixed $user): bool => $user instanceof FileUser));
}

/**
 * One user read fresh by its identifier, as the file driver's user.
 *
 * @param  mixed  $id  The user's identifier.
 * @return FileUser The user.
 */
function signInTestFind(mixed $id): FileUser
{
    Stache::clear();
    $user = is_string($id) ? User::find($id) : null;
    if (! $user instanceof FileUser) {
        throw new LogicException('No file user has that identifier.');
    }

    return $user;
}

/**
 * Sign the fixture identity in and return the refusal, failing when there is none.
 *
 * @param  Identity  $identity  The identity to sign in.
 * @return string The refusal's reason.
 */
function signInTestRefusal(Identity $identity): string
{
    try {
        app(SignInService::class)->signIn($identity);
    } catch (SignInRefused $signInRefused) {
        return $signInRefused->reason;
    }

    throw new LogicException('The sign-in was not refused.');
}

it('creates one user on a first sign-in when registration is on, and logs them in', function (): void {
    // Turn registration on and sign in
    config(['aether-sso.allow_registration' => true]);
    $user = app(SignInService::class)->signIn(signInTestIdentity());

    // Expect one user with the identity's email, name and link, logged in with a sign-in time
    $users = signInTestUsers();
    expect($users)->toHaveCount(1)
        ->and($users[0]->getAuthIdentifier())->toBe($user->getAuthIdentifier())
        ->and($users[0]->email())->toBe('pat@example.test')
        ->and($users[0]->get('name'))->toBe('Pat Doe')
        ->and($users[0]->get(UserMatcher::OBJECT_ID_KEY))->toBe('oid-pat')
        ->and($users[0]->roles()->all())->toBe([])
        ->and(Auth::guard('web')->id())->toBe($user->getAuthIdentifier())
        ->and($users[0]->lastLogin())->not->toBeNull();
});

it('creates no user and logs no one in when registration is off', function (): void {
    // Leave registration at its default and sign in
    Event::fake([SsoUserCreated::class, SsoSignedIn::class]);
    $reason = signInTestRefusal(signInTestIdentity());

    // Expect a named refusal and nothing written or announced
    expect($reason)->toBe(SignInRefused::REGISTRATION_CLOSED)
        ->and(signInTestUsers())->toBe([])
        ->and(Auth::guard('web')->check())->toBeFalse();
    Event::assertNothingDispatched();
});

it('names the reason in the refusal message', function (): void {
    // Expect the refusal's message to carry its reason
    expect(fn (): AuthUser => app(SignInService::class)->signIn(signInTestIdentity()))
        ->toThrow(SignInRefused::class, 'Sign-in refused: registration_closed.');
});

it('refuses to create a user for an identity with no email', function (): void {
    // Turn registration on and sign in without an email
    config(['aether-sso.allow_registration' => true]);
    $reason = signInTestRefusal(signInTestIdentity(email: null));

    // Expect a named refusal and no user
    expect($reason)->toBe(SignInRefused::MISSING_EMAIL)
        ->and(signInTestUsers())->toBe([]);
});

it('reuses the same user on a second sign-in', function (): void {
    // Sign in twice with registration on
    config(['aether-sso.allow_registration' => true]);
    Event::fake([SsoUserCreated::class, SsoSignedIn::class]);
    $first = app(SignInService::class)->signIn(signInTestIdentity());
    $second = app(SignInService::class)->signIn(signInTestIdentity());

    // Expect one user, created once and signed in twice
    expect(signInTestUsers())->toHaveCount(1)
        ->and($second->getAuthIdentifier())->toBe($first->getAuthIdentifier());
    Event::assertDispatchedTimes(SsoUserCreated::class, 1);
    Event::assertDispatchedTimes(SsoSignedIn::class, 2);
});

it('signs an existing user in with registration off', function (): void {
    // Save a linked user and sign in with registration at its default
    $saved = signInTestLinkedUser();

    // Expect that user signed in
    expect(app(SignInService::class)->signIn(signInTestIdentity())->getAuthIdentifier())->toBe($saved->getAuthIdentifier())
        ->and(Auth::guard('web')->id())->toBe($saved->getAuthIdentifier());
});

it('refreshes the name and email from the identity on a later sign-in', function (): void {
    // Save a linked user under an old email and name, and sign in
    $saved = signInTestLinkedUser('old@example.test', ['name' => 'Old Name']);
    app(SignInService::class)->signIn(signInTestIdentity('new@example.test', 'New Name'));

    // Expect the one user to carry the new email and name
    $users = signInTestUsers();
    expect($users)->toHaveCount(1)
        ->and($users[0]->getAuthIdentifier())->toBe($saved->getAuthIdentifier())
        ->and($users[0]->email())->toBe('new@example.test')
        ->and($users[0]->get('name'))->toBe('New Name');
});

it('keeps the name when the identity carries none', function (): void {
    // Save a linked user with a name, and sign in with no display name
    signInTestLinkedUser(data: ['name' => 'Kept Name']);
    app(SignInService::class)->signIn(signInTestIdentity(displayName: null));

    // Expect the name unchanged
    expect(signInTestUsers()[0]->get('name'))->toBe('Kept Name');
});

it('keeps the email as stored when the identity sends it in another case', function (): void {
    // Save a linked user with a capitalized email, and sign in with it lower-cased
    signInTestLinkedUser('Pat@Example.TEST');
    app(SignInService::class)->signIn(signInTestIdentity('pat@example.test'));

    // Expect the stored spelling kept
    expect(signInTestUsers()[0]->email())->toBe('Pat@Example.TEST');
});

it('looks no other user up, and logs nothing, when the email is unchanged', function (string $stored): void {
    // Save a linked user whose email matches the identity's, and sign in
    $log = Log::spy();
    signInTestLinkedUser($stored);
    app(SignInService::class)->signIn(signInTestIdentity('pat@example.test'));

    // Expect no warning about another user holding the email
    $log->shouldNotHaveReceived('warning');
})->with([
    'same spelling' => 'pat@example.test',
    'other case' => 'Pat@Example.TEST',
]);

it('keeps the email when the identity carries none', function (): void {
    // Save a linked user, and sign in with no email
    signInTestLinkedUser('kept@example.test');
    app(SignInService::class)->signIn(signInTestIdentity(email: null));

    // Expect the email unchanged
    expect(signInTestUsers()[0]->email())->toBe('kept@example.test');
});

it('keeps the email, and logs both users, when another user holds the new one', function (): void {
    // Save a linked user and another user holding the identity's email
    $log = Log::spy();
    $saved = signInTestLinkedUser('old@example.test');
    $holder = signInTestLinkedUser(objectId: null);

    // Sign in
    app(SignInService::class)->signIn(signInTestIdentity());

    // Expect the email kept and a warning naming both users
    expect(signInTestFind($saved->getAuthIdentifier())->email())->toBe('old@example.test');
    $log->shouldHaveReceived('warning')->once()->withArgs(
        static fn (string $message, array $context): bool => str_contains($message, 'another user holds')
            && $context === ['user_id' => $saved->getAuthIdentifier(), 'holder_id' => $holder->getAuthIdentifier()],
    );
});

it('counts any other mark as deactivated', function (mixed $mark): void {
    // Save a user whose mark holds a value a loose comparison would read as empty
    signInTestLinkedUser(data: [SignInService::DEACTIVATED_KEY => $mark]);

    // Expect the sign-in refused
    expect(signInTestRefusal(signInTestIdentity()))->toBe(SignInRefused::DEACTIVATED);
})->with([
    'the string 0' => '0',
    'zero' => 0,
]);

it('refuses a deactivated user when reactivation is off', function (): void {
    // Save a deactivated user and sign in
    $saved = signInTestLinkedUser(data: [SignInService::DEACTIVATED_KEY => '2026-12-01 00:00:00']);
    $reason = signInTestRefusal(signInTestIdentity());

    // Expect a named refusal, the mark kept and no one logged in
    expect($reason)->toBe(SignInRefused::DEACTIVATED)
        ->and(signInTestFind($saved->getAuthIdentifier())->get(SignInService::DEACTIVATED_KEY))->toBe('2026-12-01 00:00:00')
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('signs a deactivated user in and reactivates them when reactivation is on', function (): void {
    // Save a deactivated user, turn reactivation on and sign in
    config(['aether-sso.allow_reactivation' => true]);
    $saved = signInTestLinkedUser(data: [SignInService::DEACTIVATED_KEY => '2026-12-01 00:00:00']);
    app(SignInService::class)->signIn(signInTestIdentity());

    // Expect the mark cleared and the user logged in
    expect(signInTestUsers()[0]->get(SignInService::DEACTIVATED_KEY))->toBeNull()
        ->and(Auth::guard('web')->id())->toBe($saved->getAuthIdentifier());
});

it('treats an empty deactivation mark as active', function (mixed $mark): void {
    // Save a user whose mark holds no value, and sign in with reactivation off
    $saved = signInTestLinkedUser(data: [SignInService::DEACTIVATED_KEY => $mark]);

    // Expect the sign-in to succeed
    expect(app(SignInService::class)->signIn(signInTestIdentity())->getAuthIdentifier())->toBe($saved->getAuthIdentifier());
})->with([
    'empty string' => '',
    'false' => false,
    'null' => null,
]);

it('creates a user with no password the login form accepts', function (string $password): void {
    // Create the user through a first sign-in, then log out
    config(['aether-sso.allow_registration' => true]);
    $user = app(SignInService::class)->signIn(signInTestIdentity());
    Auth::guard('web')->logout();

    // Expect no password hash, and a password attempt to fail
    expect(signInTestFind($user->getAuthIdentifier())->passwordHash())->toBeNull()
        ->and(Auth::guard('web')->attempt(['email' => 'pat@example.test', 'password' => $password]))->toBeFalse();
})->with([
    'empty' => '',
    'a guess' => 'password',
]);

it('announces a created user and a sign-in with the user and the identity', function (): void {
    // Turn registration on and sign in
    config(['aether-sso.allow_registration' => true]);
    Event::fake([SsoUserCreated::class, SsoSignedIn::class]);
    $identity = signInTestIdentity();
    $user = app(SignInService::class)->signIn($identity);

    // Expect both events to carry this user and identity
    Event::assertDispatched(SsoUserCreated::class, static fn (SsoUserCreated $event): bool => $event->user->getAuthIdentifier() === $user->getAuthIdentifier() && $event->identity === $identity);
    Event::assertDispatched(SsoSignedIn::class, static fn (SsoSignedIn $event): bool => $event->user->getAuthIdentifier() === $user->getAuthIdentifier() && $event->identity === $identity);
});

it('lets the host gate deny a first sign-in before a user is created', function (): void {
    // Turn registration on and deny every sign-in
    config(['aether-sso.allow_registration' => true]);
    Gate::define(SignInService::POLICY, static fn (?AuthUser $user, Identity $identity): bool => false);

    // Expect a named refusal, no user and no one logged in
    expect(signInTestRefusal(signInTestIdentity()))->toBe(SignInRefused::DENIED_BY_POLICY)
        ->and(signInTestUsers())->toBe([])
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('lets the host gate deny an existing user', function (): void {
    // Save a linked user and deny every sign-in
    signInTestLinkedUser();
    Gate::define(SignInService::POLICY, static fn (?AuthUser $user, Identity $identity): bool => false);

    // Expect a named refusal and no one logged in
    expect(signInTestRefusal(signInTestIdentity()))->toBe(SignInRefused::DENIED_BY_POLICY)
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('passes the gate the matched user, or null on a first sign-in, and the identity', function (): void {
    // Record what the gate is called with, allowing every sign-in
    config(['aether-sso.allow_registration' => true]);
    $calls = [];
    Gate::define(SignInService::POLICY, static function (?AuthUser $user, Identity $identity) use (&$calls): bool {
        $calls[] = [$user?->getAuthIdentifier(), $identity->objectId];

        return true;
    });

    // Sign in twice
    $user = app(SignInService::class)->signIn(signInTestIdentity());
    app(SignInService::class)->signIn(signInTestIdentity());

    // Expect null then the user, each with the identity
    expect($calls)->toBe([[null, 'oid-pat'], [$user->getAuthIdentifier(), 'oid-pat']]);
});

it('logs in through the guard it is given', function (): void {
    // Add a second session guard and sign in through it
    config(['auth.guards.sso' => ['driver' => 'session', 'provider' => 'users']]);
    $saved = signInTestLinkedUser();
    app(SignInService::class)->signIn(signInTestIdentity(), 'sso');

    // Expect that guard, not the default one, to hold the user
    expect(Auth::guard('sso')->id())->toBe($saved->getAuthIdentifier())
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('logs in through the guard Statamic names for the Control Panel by default', function (): void {
    // Point Statamic's Control Panel at another session guard and sign in
    config(['auth.guards.sso' => ['driver' => 'session', 'provider' => 'users'], 'statamic.users.guards.cp' => 'sso']);
    $saved = signInTestLinkedUser();
    app(SignInService::class)->signIn(signInTestIdentity());

    // Expect that guard to hold the user
    expect(Auth::guard('sso')->id())->toBe($saved->getAuthIdentifier())
        ->and(Auth::guard('web')->check())->toBeFalse();
});

it('logs in through the web guard when Statamic names no Control Panel guard', function (): void {
    // Remove Statamic's guard setting and sign in
    config(['statamic.users.guards.cp' => null]);
    $saved = signInTestLinkedUser();
    app(SignInService::class)->signIn(signInTestIdentity());

    // Expect the web guard to hold the user
    expect(Auth::guard('web')->id())->toBe($saved->getAuthIdentifier());
});

it('refuses to log in through a guard that keeps no session', function (): void {
    // Add a token guard and sign in through it
    config(['auth.guards.api' => ['driver' => 'token', 'provider' => 'users']]);
    signInTestLinkedUser();

    // Expect the sign-in to stop
    expect(fn (): AuthUser => app(SignInService::class)->signIn(signInTestIdentity(), 'api'))
        ->toThrow(LogicException::class, 'keeps no session');
});
