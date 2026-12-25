<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Roles;

/**
 * The role and group handles about to be assigned to a new user, which an
 * `SsoAssigningRoles` listener may change.
 */
final class RoleAssignment
{
    /**
     * @param  list<string>  $roles  The role handles to assign.
     * @param  list<string>  $groups  The group handles to add the user to.
     */
    public function __construct(
        public array $roles,
        public array $groups,
    ) {}
}
