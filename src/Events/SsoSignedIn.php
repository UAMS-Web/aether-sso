<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Events;

use Statamic\Auth\User;
use UAMSWeb\Aether\Sso\Identity\Identity;

/**
 * Fired when a person has signed in through single sign-on, after the guard has logged them in.
 */
final readonly class SsoSignedIn
{
    /**
     * @param  User  $user  The Statamic user.
     * @param  Identity  $identity  The identity the person signed in with.
     */
    public function __construct(
        public User $user,
        public Identity $identity,
    ) {}
}
