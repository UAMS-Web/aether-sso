<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Statamic\Contracts\Auth\User;

/**
 * Lets in whom the `local_login` setting names: everyone, super users or nobody.
 */
final class DefaultLocalSignInPolicy implements LocalSignInPolicy
{
    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function allows(User $user, LocalLogin $setting): bool
    {
        return match ($setting) {
            LocalLogin::Everyone => true,
            LocalLogin::Super => $user->isSuper() === true,
            LocalLogin::Nobody => false,
        };
    }
}
