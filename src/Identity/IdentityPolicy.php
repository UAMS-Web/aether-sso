<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Identity;

/**
 * Decides whether an identity may sign in to this site at all, before any
 * user is looked up: the tenant it belongs to and the domain of its email.
 */
final readonly class IdentityPolicy
{
    /**
     * @param  string|null  $tenantId  The tenant an identity must belong to; null or empty accepts any.
     * @param  list<string>  $allowedDomains  The email domains that may sign in; empty allows every domain.
     */
    public function __construct(
        private ?string $tenantId,
        private array $allowedDomains,
    ) {}

    /**
     * Build the policy from the `tenant_id` and `allowed_domains` settings.
     *
     * @param  array<string, mixed>  $config  The add-on's settings, as `config('aether-sso')` returns them.
     * @return self The policy those settings describe.
     */
    public static function fromConfig(array $config): self
    {
        // Read the tenant, treating empty as unset
        $tenantId = is_string($config['tenant_id'] ?? null) && trim($config['tenant_id']) !== '' ? mb_strtolower(trim($config['tenant_id'])) : null;

        // Read the domains, lower-cased and without empties
        $domains = is_array($config['allowed_domains'] ?? null) ? $config['allowed_domains'] : [];
        $domains = array_values(array_filter(
            array_map(static fn (mixed $domain): string => is_string($domain) ? mb_strtolower(trim($domain)) : '', $domains),
            static fn (string $domain): bool => $domain !== '',
        ));

        return new self($tenantId, $domains);
    }

    /**
     * Refuse an identity this site does not accept.
     *
     * @param  Identity  $identity  The identity to check.
     *
     * @throws IdentityRefused When the tenant differs from the configured one, or the email domain is not allowed.
     */
    public function check(Identity $identity): void
    {
        // Refuse another tenant when one is configured
        if ($this->tenantId !== null && $identity->tenantId !== $this->tenantId) {
            throw IdentityRefused::because(IdentityRefused::TENANT_MISMATCH);
        }

        // Refuse a domain outside the list when the list is set
        if ($this->allowedDomains !== [] && ! in_array($identity->emailDomain(), $this->allowedDomains, true)) {
            throw IdentityRefused::because(IdentityRefused::DOMAIN_NOT_ALLOWED);
        }
    }
}
