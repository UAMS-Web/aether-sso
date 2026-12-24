<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Identity;

/**
 * The person an identity provider vouched for, read from the attributes it
 * released and normalized so that two sign-ins by one person compare equal.
 *
 * Built by `fromClaims()`, which reads each field through the `claim_map`
 * setting, so a differently configured provider needs no code change.
 */
final readonly class Identity
{
    /**
     * @param  string  $objectId  The provider's stable identifier for the person, trimmed and lower-cased.
     * @param  string|null  $tenantId  The provider tenant the person belongs to, trimmed and lower-cased.
     * @param  string|null  $principalName  The person's user principal name, trimmed and lower-cased.
     * @param  string|null  $email  The person's email, trimmed and lower-cased; the principal name when none was released and it holds an `@`.
     * @param  string|null  $firstName  The person's given name, trimmed.
     * @param  string|null  $lastName  The person's family name, trimmed.
     * @param  string|null  $displayName  The name to show; first and last name, then the principal name, when none was released.
     */
    public function __construct(
        public string $objectId,
        public ?string $tenantId,
        public ?string $principalName,
        public ?string $email,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $displayName,
    ) {}

    /**
     * Build an identity from the attributes a provider released.
     *
     * An attribute may arrive as one string or as a list of values, as a SAML
     * attribute statement allows; the first non-empty string is used.
     *
     * @param  array<string, mixed>  $claims  The released attributes, keyed by attribute name.
     * @param  array<string, string|null>  $claimMap  The attribute name for each field: `object_id`, `tenant_id`, `principal_name`, `email`, `first_name`, `last_name`, `display_name`.
     * @return self The normalized identity.
     *
     * @throws IdentityRefused When no object identifier was released.
     */
    public static function fromClaims(array $claims, array $claimMap): self
    {
        // Read each field through its mapped attribute name; an unmapped field reads nothing
        $read = static fn (string $field): ?string => isset($claimMap[$field]) && $claimMap[$field] !== ''
            ? self::firstString($claims[$claimMap[$field]] ?? null)
            : null;

        // Lower-case the identifiers, which the provider treats as case-insensitive
        $objectId = self::lower($read('object_id'));
        $principalName = self::lower($read('principal_name'));
        $firstName = $read('first_name');
        $lastName = $read('last_name');

        // Refuse an identity with nothing stable to match on
        if ($objectId === null) {
            throw IdentityRefused::because(IdentityRefused::MISSING_OBJECT_ID);
        }

        // Fall back to the principal name for an email when it is an address
        $email = self::lower($read('email'))
            ?? ($principalName !== null && str_contains($principalName, '@') ? $principalName : null);

        // Fall back to first and last name, then the principal name, for the display name
        $fullName = trim(($firstName ?? '').' '.($lastName ?? ''));
        $displayName = $read('display_name') ?? ($fullName !== '' ? $fullName : $principalName);

        return new self($objectId, self::lower($read('tenant_id')), $principalName, $email, $firstName, $lastName, $displayName);
    }

    /**
     * The domain of the identity's email, if it has one.
     *
     * @return string|null The part after the last `@`, or null without an email.
     */
    public function emailDomain(): ?string
    {
        // Without an email there is no domain
        if ($this->email === null) {
            return null;
        }

        // Take the part after the last @, if there is one
        $at = strrpos($this->email, '@');

        return $at === false ? null : substr($this->email, $at + 1);
    }

    /**
     * The first non-empty string in an attribute value, trimmed.
     *
     * @param  mixed  $value  A string, a list of values, or anything else.
     * @return string|null The trimmed string, or null when there is none.
     */
    private static function firstString(mixed $value): ?string
    {
        // Look through a list of values in order
        foreach (is_array($value) ? $value : [$value] as $item) {
            if (is_string($item) && trim($item) !== '') {
                return trim($item);
            }
        }

        return null;
    }

    /**
     * Lower-case a value, keeping null.
     *
     * @param  string|null  $value  The value to lower-case.
     * @return string|null The lower-cased value, or null.
     */
    private static function lower(?string $value): ?string
    {
        return $value === null ? null : mb_strtolower($value);
    }
}
