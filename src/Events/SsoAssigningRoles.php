<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Events;

use Statamic\Auth\User;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Roles\RoleAssignment;

/**
 * Fired before the default roles and groups are given to a new user. A
 * listener changes the result by editing the assignment; a role or group that
 * does not exist, or that grants super access, is still refused afterwards.
 */
final readonly class SsoAssigningRoles
{
    /**
     * @param  User  $user  The new user, not yet saved.
     * @param  Identity  $identity  The identity it was created for.
     * @param  RoleAssignment  $assignment  The handles about to be assigned.
     */
    public function __construct(
        public User $user,
        public Identity $identity,
        public RoleAssignment $assignment,
    ) {}
}
