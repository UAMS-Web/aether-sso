<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use RuntimeException;

/**
 * A sign-in this site will not complete, for a reason the person can be shown.
 *
 * The reason is one of the constants below, so a route can show a message for
 * each without parsing text.
 */
final class SignInRefused extends RuntimeException
{
    /**
     * No user is this person yet, and `allow_registration` is off.
     */
    public const string REGISTRATION_CLOSED = 'registration_closed';

    /**
     * A user would be created, but the identity carries no email to create it with.
     */
    public const string MISSING_EMAIL = 'missing_email';

    /**
     * The user is deactivated, and `allow_reactivation` is off.
     */
    public const string DEACTIVATED = 'deactivated';

    /**
     * The host's `aether-sso.authenticate` gate denied the sign-in.
     */
    public const string DENIED_BY_POLICY = 'denied_by_policy';

    /**
     * @param  string  $reason  Why the sign-in was refused, one of the constants above.
     */
    private function __construct(public readonly string $reason)
    {
        parent::__construct('Sign-in refused: '.$reason.'.');
    }

    /**
     * Refuse a sign-in for a reason.
     *
     * @param  string  $reason  Why the sign-in was refused, one of the constants above.
     * @return self The refusal to throw.
     */
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
