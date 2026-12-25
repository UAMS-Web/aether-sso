<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Events;

use Statamic\Auth\User;
use UAMSWeb\Aether\Sso\Identity\Identity;

/**
 * Fired after roles and groups are given to a new user, before sign-in saves it.
 */
final readonly class SsoRolesAssigned
{
    /**
     * @param  User  $user  The new user.
     * @param  Identity  $identity  The identity it was created for.
     * @param  list<string>  $roles  The role handles assigned.
     * @param  list<string>  $groups  The group handles the user was added to.
     */
    public function __construct(
        public User $user,
        public Identity $identity,
        public array $roles,
        public array $groups,
    ) {}
}
