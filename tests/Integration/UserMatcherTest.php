<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Statamic\Auth\User as AuthUser;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\IdentityRefused;
use UAMSWeb\Aether\Sso\Identity\ObjectIdentifierConflict;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;

/**
 * Matching an identity to one Statamic user through the user repository,
 * against the file driver in a directory of this test's own.
 *
 * @command  vendor/bin/pest tests/Integration/UserMatcherTest.php
 */
beforeEach(function (): void {
    // Give this test its own users directory, so parallel workers share nothing
    $this->usersDirectory = sys_get_temp_dir().'/aether-sso-users-'.uniqid('', true);
    File::ensureDirectoryExists($this->usersDirectory);
    config(['statamic.stache.stores.users.directory' => $this->usersDirectory]);
    $store = Stache::store('users');
    if ($store instanceof Store) {
        $store->directory($this->usersDirectory);
    }
    Stache::clear();
});

afterEach(function (): void {
    // Remove this test's users
    File::deleteDirectory($this->usersDirectory);
});

/**
 * Save a user with the given email and, optionally, a stored object identifier.
 *
 * @param  string  $email  The user's email.
 * @param  string|null  $objectId  The stored object identifier, if any.
 * @return AuthUser The saved user.
 */
function userMatcherTestUser(string $email, ?string $objectId = null): AuthUser
{
    // Make a user through the repository, of the driver's own class
    $user = User::make();
    if (! $user instanceof AuthUser) {
        throw new LogicException('The user repository made a user that is not a Statamic user.');
    }

    // Give it the email and identifier, and save it
    $user->email($email);
    if ($objectId !== null) {
        $user->set(UserMatcher::OBJECT_ID_KEY, $objectId);
    }
    $user->save();

    return $user;
}

/**
 * The object identifier stored on a user, read back through the repository.
 *
 * @param  AuthUser  $saved  The user as it was saved.
 * @return mixed The stored identifier, or null when the user holds none or is gone.
 */
function userMatcherTestStoredObjectId(AuthUser $saved): mixed
{
    // Find the user by email among every user the repository holds
    foreach (User::all()->all() as $user) {
        if ($user instanceof AuthUser && $user->email() === $saved->email()) {
            return $user->get(UserMatcher::OBJECT_ID_KEY);
        }
    }

    return null;
}

/**
 * An identity with the given object identifier and email.
 *
 * @param  string  $objectId  The identity's object identifier.
 * @param  string|null  $email  The identity's email.
 * @return Identity The identity.
 */
function userMatcherTestIdentity(string $objectId, ?string $email): Identity
{
    return new Identity($objectId, null, null, $email, null, null, null);
}

it('finds a user by stored object identifier, trimmed and compared case-insensitively, before email', function (): void {
    // Save the linked user and another user holding the identity's email
    $linked = userMatcherTestUser('old-address@example.test', ' OID-1 ');
    userMatcherTestUser('pat@example.test');

    // Expect the identifier to win over the email
    expect((new UserMatcher)->match(userMatcherTestIdentity('oid-1', 'pat@example.test'))?->email())->toBe($linked->email());
});

it('links a user found by email on first sign-in', function (): void {
    // Save an unlinked user whose email differs only in case and surrounding spaces
    $user = userMatcherTestUser(' Pat@Example.test ');

    // Match it
    $matched = (new UserMatcher)->match(userMatcherTestIdentity('oid-1', 'pat@example.test'));

    // Expect it matched and the identifier saved through the repository
    expect($matched?->email())->toBe($user->email())
        ->and(userMatcherTestStoredObjectId($user))->toBe('oid-1');
});

it('refuses a user found by email who is linked to a different identifier', function (): void {
    // Save a user linked to someone else
    $user = userMatcherTestUser('pat@example.test', 'oid-2');

    // Expect the refusal, and the stored link left as it was
    expect(fn (): ?UserContract => (new UserMatcher)->match(userMatcherTestIdentity('oid-1', 'pat@example.test')))
        ->toThrow(IdentityRefused::class, 'Sign-in refused: linked_to_another_identity.')
        ->and(userMatcherTestStoredObjectId($user))->toBe('oid-2');
});

it('treats an empty stored identifier as unlinked', function (): void {
    // Save a user with a blank identifier
    $user = userMatcherTestUser('pat@example.test', '  ');

    // Expect it linked to the signing-in identity
    expect((new UserMatcher)->match(userMatcherTestIdentity('oid-1', 'pat@example.test'))?->email())->toBe($user->email())
        ->and(userMatcherTestStoredObjectId($user))->toBe('oid-1');
});

it('blocks sign-in and logs only the identifier when two users hold it', function (): void {
    // Save two users holding one identifier
    userMatcherTestUser('pat@example.test', 'oid-1');
    userMatcherTestUser('lee@example.test', 'OID-1');
    $log = Log::spy();

    // Expect the conflict, naming the identifier and the count
    expect(fn (): ?UserContract => (new UserMatcher)->match(userMatcherTestIdentity('oid-1', 'pat@example.test')))
        ->toThrow(ObjectIdentifierConflict::class, '2 users hold object identifier oid-1; sign-in is blocked until one remains.');

    // Expect one log entry carrying the identifier and count, and no email
    $log->shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['object_id' => 'oid-1', 'user_count' => 2]
            && ! str_contains($message, '@'),
    );
});

it('finds no user when neither identifier nor email matches', function (?string $email): void {
    // Save an unrelated user
    userMatcherTestUser('lee@example.test', 'oid-2');

    // Expect no match, and nothing linked
    expect((new UserMatcher)->match(userMatcherTestIdentity('oid-1', $email)))->toBeNull()
        ->and(array_filter(User::all()->all(), static fn (mixed $user): bool => $user instanceof AuthUser && $user->get(UserMatcher::OBJECT_ID_KEY) === 'oid-1'))->toHaveCount(0);
})->with(['another email' => ['pat@example.test'], 'no email' => [null]]);

it('matches through the users this test saved, so an empty result means none', function (): void {
    // Save one user and read it back through the repository
    userMatcherTestUser('pat@example.test');

    // Expect the repository to see exactly that user in this test's directory
    expect(User::all()->map->email()->all())->toBe(['pat@example.test']);
});
