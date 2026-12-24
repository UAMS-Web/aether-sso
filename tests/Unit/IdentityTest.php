<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\IdentityRefused;

/**
 * Building an identity from released attributes: the claim map, normalization,
 * the email fallback and the display-name fallback.
 *
 * @command  vendor/bin/pest tests/Unit/IdentityTest.php
 */

/**
 * A claim map naming each field by a short attribute name.
 *
 * @return array<string, string> The attribute name for each field.
 */
function identityTestClaimMap(): array
{
    return [
        'object_id' => 'oid',
        'tenant_id' => 'tid',
        'principal_name' => 'upn',
        'email' => 'mail',
        'first_name' => 'given',
        'last_name' => 'surname',
        'display_name' => 'display',
    ];
}

it('reads every field through the claim map and normalizes the identifiers', function (): void {
    // Build an identity from attributes with stray case and spaces
    $identity = Identity::fromClaims([
        'oid' => '  0A1B2C3D-AAAA-BBBB-CCCC-DDDDEEEEFFFF ',
        'tid' => ' TENANT-FIXTURE ',
        'upn' => ' Pat.Doe@Example.TEST ',
        'mail' => ' Pat.Doe@Mail.Example.TEST ',
        'given' => ' Pat ',
        'surname' => ' Doe ',
        'display' => ' Pat Doe (Staff) ',
    ], identityTestClaimMap());

    // Expect identifiers lower-cased and trimmed, names only trimmed
    expect($identity)->toEqual(new Identity(
        '0a1b2c3d-aaaa-bbbb-cccc-ddddeeeeffff',
        'tenant-fixture',
        'pat.doe@example.test',
        'pat.doe@mail.example.test',
        'Pat',
        'Doe',
        'Pat Doe (Staff)',
    ));
});

it('reads an attribute released as a list of values', function (): void {
    // Build an identity whose attributes arrive as lists, the first entry empty
    $identity = Identity::fromClaims(['oid' => ['', 'OID-1'], 'mail' => ['First@Example.test', 'second@example.test']], identityTestClaimMap());

    // Expect the first non-empty value of each
    expect($identity->objectId)->toBe('oid-1')
        ->and($identity->email)->toBe('first@example.test');
});

it('falls back to the principal name for the email when it is an address', function (): void {
    // Build an identity that released no email
    $identity = Identity::fromClaims(['oid' => 'oid-1', 'upn' => 'Pat@Example.test'], identityTestClaimMap());

    // Expect the principal name to stand in
    expect($identity->email)->toBe('pat@example.test');
});

it('leaves the email empty when the principal name is not an address', function (): void {
    // Build an identity whose principal name has no @
    $identity = Identity::fromClaims(['oid' => 'oid-1', 'upn' => 'pat_doe', 'mail' => '  '], identityTestClaimMap());

    // Expect no email
    expect($identity->email)->toBeNull()
        ->and($identity->emailDomain())->toBeNull();
});

it('falls back to first and last name, then the principal name, for the display name', function (array $claims, ?string $expected): void {
    // Build an identity with no display name released
    $identity = Identity::fromClaims(['oid' => 'oid-1', ...array_filter($claims, is_string(...), ARRAY_FILTER_USE_KEY)], identityTestClaimMap());

    // Expect the fallback in order
    expect($identity->displayName)->toBe($expected);
})->with([
    'first and last' => [['given' => 'Pat', 'surname' => 'Doe', 'upn' => 'pat@example.test'], 'Pat Doe'],
    'first only' => [['given' => 'Pat', 'upn' => 'pat@example.test'], 'Pat'],
    'last only' => [['surname' => 'Doe', 'upn' => 'pat@example.test'], 'Doe'],
    'principal name' => [['upn' => 'Pat@Example.test'], 'pat@example.test'],
    'nothing' => [[], null],
]);

it('refuses an identity with no object identifier', function (mixed $oid): void {
    // Build an identity whose object identifier is missing or blank
    $build = static fn (): Identity => Identity::fromClaims(['oid' => $oid, 'mail' => 'pat@example.test'], identityTestClaimMap());

    // Expect the refusal, with its reason
    expect($build)->toThrow(IdentityRefused::class, 'Sign-in refused: missing_object_id.');
})->with(['missing' => [null], 'blank' => ['   '], 'not a string' => [42]]);

it('reads nothing for a field the claim map leaves out or names as empty', function (): void {
    // Build an identity with a map that names only the object identifier
    $identity = Identity::fromClaims(['oid' => 'oid-1', 'mail' => 'pat@example.test', '' => 'stray@example.test'], ['object_id' => 'oid', 'email' => '']);

    // Expect every other field empty
    expect($identity)->toEqual(new Identity('oid-1', null, null, null, null, null, null));
});

it('gives the domain after the last @ of the email', function (): void {
    // Build an identity with an email
    $identity = Identity::fromClaims(['oid' => 'oid-1', 'mail' => 'pat@sub.example.test'], identityTestClaimMap());

    // Expect the domain
    expect($identity->emailDomain())->toBe('sub.example.test');
});

it('gives no domain for an email without an @', function (): void {
    // Build an identity whose released email is not an address
    $identity = Identity::fromClaims(['oid' => 'oid-1', 'mail' => 'pat_doe'], identityTestClaimMap());

    // Expect the email kept and no domain
    expect($identity->email)->toBe('pat_doe')
        ->and($identity->emailDomain())->toBeNull();
});
