<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Identity;

use RuntimeException;

/**
 * A sign-in that must not proceed, with the reason as a fixed code.
 *
 * The message carries the code only, never a name, an email or an
 * identifier, so a caller may log it as it is.
 */
final class IdentityRefused extends RuntimeException
{
    /**
     * The provider released no object identifier.
     */
    public const string MISSING_OBJECT_ID = 'missing_object_id';

    /**
     * The identity belongs to a tenant other than the configured one.
     */
    public const string TENANT_MISMATCH = 'tenant_mismatch';

    /**
     * The identity's email domain is not in `allowed_domains`, or it has no email while the list is set.
     */
    public const string DOMAIN_NOT_ALLOWED = 'domain_not_allowed';

    /**
     * The user with the identity's email is linked to a different object identifier.
     */
    public const string LINKED_TO_ANOTHER_IDENTITY = 'linked_to_another_identity';

    /**
     * @param  string  $reason  One of this class's reason codes.
     */
    private function __construct(public readonly string $reason)
    {
        parent::__construct('Sign-in refused: '.$reason.'.');
    }

    /**
     * Refuse a sign-in for the given reason.
     *
     * @param  string  $reason  One of this class's reason codes.
     * @return self The exception to throw.
     */
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
