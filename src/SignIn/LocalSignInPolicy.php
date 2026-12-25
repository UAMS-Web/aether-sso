<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Statamic\Contracts\Auth\User;

/**
 * Decides who may sign in any way but single sign-on.
 *
 * A host binds its own policy in place of `DefaultLocalSignInPolicy` to let a
 * named user through, and may wrap the default to keep its rules for everyone
 * else.
 */
interface LocalSignInPolicy
{
    /**
     * Whether a user may sign in other than through single sign-on.
     *
     * @param  User  $user  The user signing in.
     * @param  LocalLogin  $setting  The `local_login` setting being enforced.
     * @return bool True to let the user in.
     */
    public function allows(User $user, LocalLogin $setting): bool;
}
