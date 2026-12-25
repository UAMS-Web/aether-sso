<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Statamic\Auth\User;

/**
 * Reads the mark that deactivates a user, `SignInService::DEACTIVATED_KEY`.
 */
final class Deactivation
{
    /**
     * Whether a user is marked deactivated.
     *
     * @param  mixed  $user  The user to read; anything but a Statamic user is never marked.
     * @return bool True when the mark holds any value but null, an empty string or false.
     */
    public static function marks(mixed $user): bool
    {
        return $user instanceof User && ! in_array($user->get(SignInService::DEACTIVATED_KEY), [null, '', false], true);
    }
}
