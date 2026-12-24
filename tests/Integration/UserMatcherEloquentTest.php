<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Statamic\Auth\Eloquent\User as EloquentUser;
use Statamic\Auth\User as AuthUser;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Contracts\Auth\UserRepository;
use Statamic\Facades\User;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\IdentityRefused;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;

/**
 * The matcher against Statamic's Eloquent user driver, on a users table built
 * as a site's would be, plus the column the add-on's migration adds.
 *
 * The database is Testbench's in-memory SQLite, one per process, so parallel
 * workers share nothing.
 *
 * @command  vendor/bin/pest tests/Integration/UserMatcherEloquentTest.php
 */
beforeEach(function (): void {
    // Build the users table Statamic's Eloquent driver expects
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->unique();
        $table->string('password')->nullable();
        $table->boolean('super')->default(false);
        $table->string('avatar')->nullable();
        $table->json('preferences')->nullable();
        $table->timestamp('last_login')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    // Build the role and group pivot tables Statamic's auth migration creates
    foreach (['role_user' => 'role_id', 'group_user' => 'group_id'] as $pivot => $key) {
        Schema::create($pivot, function (Blueprint $table) use ($key): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string($key);
        });
    }

    // Add the add-on's column with its own migration
    $migration = require dirname(__DIR__, 2).'/database/migrations/add_entra_object_id_to_users_table.php';
    if (! is_object($migration) || ! method_exists($migration, 'up')) {
        throw new LogicException('The migration file did not return a migration.');
    }
    $migration->up();

    // Switch Statamic to the Eloquent driver for this test
    config(['statamic.users.repository' => 'eloquent']);
    app()->forgetInstance(UserRepository::class);
    app()->bind(UserContract::class, EloquentUser::class);
    Facade::clearResolvedInstances();
});

/**
 * Save a user with the given email and, optionally, a stored object identifier.
 *
 * @param  string  $email  The user's email.
 * @param  string|null  $objectId  The stored object identifier, if any.
 * @return AuthUser The saved user.
 */
function userMatcherEloquentTestUser(string $email, ?string $objectId = null): AuthUser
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
function userMatcherEloquentTestStoredObjectId(AuthUser $saved): mixed
{
    // Find the user by email among every user the repository holds
    foreach (User::all()->all() as $user) {
        if ($user instanceof AuthUser && $user->email() === $saved->email()) {
            return $user->get(UserMatcher::OBJECT_ID_KEY);
        }
    }

    return null;
}

it('runs on the Eloquent driver, so the cases below test that driver', function (): void {
    // Save a user through the repository
    $user = userMatcherEloquentTestUser('pat@example.test');

    // Expect an Eloquent user, stored as a row
    expect($user)->toBeInstanceOf(EloquentUser::class)
        ->and(Schema::getColumnListing('users'))->toContain('entra_object_id')
        ->and(DB::table('users')->where('email', 'pat@example.test')->count())->toBe(1);
});

it('links a user found by email and finds it by identifier on the next sign-in', function (): void {
    // Save an unlinked user
    $user = userMatcherEloquentTestUser('Pat@Example.test');
    $identity = new Identity('oid-1', null, null, 'pat@example.test', null, null, null);

    // Match twice: first by email, then by the stored identifier
    $first = (new UserMatcher)->match($identity);
    $second = (new UserMatcher)->match(new Identity('oid-1', null, null, 'changed@example.test', null, null, null));

    // Expect the same user both times, with the link in its column
    expect($first?->email())->toBe($user->email())
        ->and($second?->email())->toBe($user->email())
        ->and(DB::table('users')->where('email', $user->email())->value('entra_object_id'))->toBe('oid-1');
});

it('refuses a user found by email who is linked to a different identifier', function (): void {
    // Save a user linked to someone else
    userMatcherEloquentTestUser('pat@example.test', 'oid-2');

    // Expect the refusal
    expect(fn (): ?UserContract => (new UserMatcher)->match(new Identity('oid-1', null, null, 'pat@example.test', null, null, null)))
        ->toThrow(IdentityRefused::class, 'Sign-in refused: linked_to_another_identity.');
});
