<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Identity;

use Illuminate\Support\Facades\Log;
use Statamic\Auth\User;
use Statamic\Facades\User as Users;

/**
 * Finds the one Statamic user an identity is, linking it on first sign-in.
 *
 * Matching is where an account is taken over when an address is reassigned,
 * so the order is fixed: the stored object identifier first, then the email,
 * and a user found by email who is already linked to a different identifier is
 * refused; its link never moves.
 *
 * Users are read and written only through Statamic's user repository (the
 * `User` facade), so the matcher works with the file and Eloquent drivers
 * alike. It reads every user to compare identifiers, since the repository
 * offers no driver-independent query on a data key.
 */
final class UserMatcher
{
    /**
     * The user data key the provider's object identifier is stored under.
     */
    public const string OBJECT_ID_KEY = 'entra_object_id';

    /**
     * Find the user an identity is, linking a user found by email.
     *
     * @param  Identity  $identity  The normalized identity of the person signing in.
     * @return User|null The matched user, or null when no user is this person yet.
     *
     * @throws ObjectIdentifierConflict When more than one user holds the identity's object identifier.
     * @throws IdentityRefused When the user with the identity's email is linked to a different object identifier.
     */
    public function match(Identity $identity): ?User
    {
        // Read every user through the repository; both drivers' users extend Statamic's base user
        $users = array_values(array_filter(Users::all()->all(), static fn (mixed $user): bool => $user instanceof User));

        // Find the users already linked to this identifier
        $linked = array_values(array_filter($users, fn (User $user): bool => $this->storedObjectId($user) === $identity->objectId));

        // Block sign-in when the identifier is shared, logging only the identifier
        if (count($linked) > 1) {
            Log::error('Aether SSO: more than one user holds one object identifier; sign-in is blocked.', [
                'object_id' => $identity->objectId,
                'user_count' => count($linked),
            ]);

            throw new ObjectIdentifierConflict($identity->objectId, count($linked));
        }

        // Take the linked user when there is one
        if ($linked !== []) {
            return $linked[0];
        }

        // Without an email there is nothing else to match on
        if ($identity->email === null) {
            return null;
        }

        // Find the user with this email, compared case-insensitively
        $byEmail = array_values(array_filter($users, static fn (User $user): bool => is_string($user->email()) && mb_strtolower(trim($user->email())) === $identity->email));
        if ($byEmail === []) {
            return null;
        }

        // Refuse a user already linked to someone else
        $user = $byEmail[0];
        if ($this->storedObjectId($user) !== null) {
            throw IdentityRefused::because(IdentityRefused::LINKED_TO_ANOTHER_IDENTITY);
        }

        // Link the user to this identity on first sign-in
        $user->set(self::OBJECT_ID_KEY, $identity->objectId);
        $user->save();

        return $user;
    }

    /**
     * The object identifier a user is linked to, normalized as an identity's is.
     *
     * @param  User  $user  The user to read.
     * @return string|null The stored identifier, or null when the user is not linked.
     */
    private function storedObjectId(User $user): ?string
    {
        // Read the stored value, treating an empty or non-string one as unlinked
        $stored = $user->get(self::OBJECT_ID_KEY);

        return is_string($stored) && trim($stored) !== '' ? mb_strtolower(trim($stored)) : null;
    }
}
