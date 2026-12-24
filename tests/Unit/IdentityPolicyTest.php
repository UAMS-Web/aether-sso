<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\IdentityPolicy;
use UAMSWeb\Aether\Sso\Identity\IdentityRefused;

/**
 * The tenant and allowed-domain checks an identity passes before any user is
 * looked up.
 *
 * @command  vendor/bin/pest tests/Unit/IdentityPolicyTest.php
 */

/**
 * An identity with the given tenant and email.
 *
 * @param  string|null  $tenantId  The identity's tenant.
 * @param  string|null  $email  The identity's email.
 * @return Identity The identity.
 */
function identityPolicyTestIdentity(?string $tenantId, ?string $email): Identity
{
    return new Identity('oid-1', $tenantId, null, $email, null, null, null);
}

/**
 * The reason a policy refuses an identity, or null when it accepts it.
 *
 * @param  IdentityPolicy  $policy  The policy to apply.
 * @param  Identity  $identity  The identity to check.
 * @return string|null The refusal reason, or null.
 */
function identityPolicyTestReason(IdentityPolicy $policy, Identity $identity): ?string
{
    try {
        $policy->check($identity);
    } catch (IdentityRefused $identityRefused) {
        return $identityRefused->reason;
    }

    return null;
}

it('accepts the configured tenant, compared case-insensitively', function (): void {
    // Build a policy for one tenant
    $policy = IdentityPolicy::fromConfig(['tenant_id' => ' Tenant-A ', 'allowed_domains' => []]);

    // Expect that tenant accepted
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity('tenant-a', 'pat@example.test')))->toBeNull();
});

it('refuses another tenant, or none, when a tenant is configured', function (?string $tenantId): void {
    // Build a policy for one tenant
    $policy = IdentityPolicy::fromConfig(['tenant_id' => 'tenant-a', 'allowed_domains' => []]);

    // Expect any other tenant refused
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity($tenantId, 'pat@example.test')))->toBe(IdentityRefused::TENANT_MISMATCH);
})->with(['another tenant' => ['tenant-b'], 'no tenant' => [null]]);

it('accepts any tenant when none is configured', function (mixed $configured): void {
    // Build a policy with no tenant set
    $policy = IdentityPolicy::fromConfig(['tenant_id' => $configured, 'allowed_domains' => []]);

    // Expect an identity from any tenant accepted
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity('tenant-b', 'pat@example.test')))->toBeNull();
})->with(['null' => [null], 'empty' => ['  ']]);

it('accepts an allowed domain, compared case-insensitively', function (): void {
    // Build a policy for two domains, one written in capitals
    $policy = IdentityPolicy::fromConfig(['tenant_id' => null, 'allowed_domains' => [' Example.TEST ', 'uams.example.test', '']]);

    // Expect an address in either accepted
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity(null, 'pat@example.test')))->toBeNull()
        ->and(identityPolicyTestReason($policy, identityPolicyTestIdentity(null, 'lee@uams.example.test')))->toBeNull();
});

it('refuses a domain outside the list, a subdomain, or no email at all', function (?string $email): void {
    // Build a policy for one domain
    $policy = IdentityPolicy::fromConfig(['tenant_id' => null, 'allowed_domains' => ['example.test']]);

    // Expect the identity refused
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity(null, $email)))->toBe(IdentityRefused::DOMAIN_NOT_ALLOWED);
})->with(['another domain' => ['pat@other.test'], 'a subdomain' => ['pat@sub.example.test'], 'no email' => [null]]);

it('allows every domain when the list is empty', function (mixed $domains, ?string $email): void {
    // Build a policy with no domains listed
    $policy = IdentityPolicy::fromConfig(['tenant_id' => null, 'allowed_domains' => $domains]);

    // Expect any address, or none, accepted
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity(null, $email)))->toBeNull();
})->with([
    'empty list' => [[], 'pat@anywhere.test'],
    'only blanks' => [['', '  '], 'pat@anywhere.test'],
    'not a list' => [null, 'pat@anywhere.test'],
    'only non-strings' => [[42, null], 'pat@anywhere.test'],
    'no email' => [[], null],
]);

it('checks the tenant before the domain', function (): void {
    // Build a policy that both checks would refuse
    $policy = IdentityPolicy::fromConfig(['tenant_id' => 'tenant-a', 'allowed_domains' => ['example.test']]);

    // Expect the tenant reason
    expect(identityPolicyTestReason($policy, identityPolicyTestIdentity('tenant-b', 'pat@other.test')))->toBe(IdentityRefused::TENANT_MISMATCH);
});
