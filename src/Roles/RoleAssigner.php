<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Roles;

use Statamic\Auth\User;
use UAMSWeb\Aether\Sso\Identity\Identity;

/**
 * Gives a user that sign-in has just created its roles and groups.
 *
 * The sign-in service calls it once, for a new user, before saving the user,
 * and never for an existing one. A later claim mapping replaces the default
 * implementation by binding another class to this interface.
 */
interface RoleAssigner
{
    /**
     * Set the roles and groups of a user sign-in has just created.
     *
     * @param  User  $user  The new user, not yet saved.
     * @param  Identity  $identity  The identity it was created for.
     */
    public function assign(User $user, Identity $identity): void;
}
