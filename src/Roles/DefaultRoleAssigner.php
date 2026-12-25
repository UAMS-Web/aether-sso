<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Roles;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use Statamic\Auth\User;
use Statamic\Facades\Role;
use Statamic\Facades\UserGroup;
use UAMSWeb\Aether\Sso\Events\SsoAssigningRoles;
use UAMSWeb\Aether\Sso\Events\SsoRolesAssigned;
use UAMSWeb\Aether\Sso\Identity\Identity;

/**
 * Gives every new user the roles and groups the `default_roles` and
 * `default_groups` settings name, and reads no claim (Option A on
 * UAMS-Web/aether-sso#5).
 *
 * A handle that names no role or group is logged and skipped, so a typo in the
 * settings never blocks a sign-in. A role or group that grants super access is
 * never assigned, whoever named it.
 */
final readonly class DefaultRoleAssigner implements RoleAssigner
{
    /**
     * @param  Dispatcher  $events  Receives the assignment events.
     * @param  Config  $config  Holds the add-on's settings.
     */
    public function __construct(
        private Dispatcher $events,
        private Config $config,
    ) {}

    /**
     * Set the configured roles and groups on a user sign-in has just created.
     *
     * @param  User  $user  The new user, not yet saved.
     * @param  Identity  $identity  The identity it was created for.
     */
    public function assign(User $user, Identity $identity): void
    {
        // Start from the settings and let listeners change the result
        $assignment = new RoleAssignment($this->handles('default_roles'), $this->handles('default_groups'));
        $this->events->dispatch(new SsoAssigningRoles($user, $identity, $assignment));

        // Assign each role that exists and grants no super access
        $roles = [];
        foreach ($assignment->roles as $handle) {
            $role = Role::find($handle);
            if ($role === null || $role->isSuper()) {
                Log::error('Aether SSO: did not assign a role to a new user, because '.($role === null ? 'no role has that handle' : 'it grants super access').'.', ['role' => $handle]);

                continue;
            }

            $user->assignRole($role);
            $roles[] = $handle;
        }

        // Add the user to each group that exists and grants no super access
        $groups = [];
        foreach ($assignment->groups as $handle) {
            $group = UserGroup::find($handle);
            if ($group === null || $group->isSuper()) {
                Log::error('Aether SSO: did not add a new user to a group, because '.($group === null ? 'no group has that handle' : 'it grants super access').'.', ['group' => $handle]);

                continue;
            }

            $user->addToGroup($group);
            $groups[] = $handle;
        }

        $this->events->dispatch(new SsoRolesAssigned($user, $identity, $roles, $groups));
    }

    /**
     * The handles a setting lists, as strings.
     *
     * @param  string  $key  The setting, under `aether-sso`.
     * @return list<string> The handles, in order.
     */
    private function handles(string $key): array
    {
        $value = $this->config->get('aether-sso.'.$key);

        return array_values(array_filter(is_array($value) ? $value : [], is_string(...)));
    }
}
