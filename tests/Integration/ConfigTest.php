<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * The settings `config/aether-sso.php` declares: their defaults, the
 * environment variable each reads, and that the add-on stays inert while
 * single sign-on is off.
 *
 * @command  vendor/bin/pest tests/Integration/ConfigTest.php
 */

/**
 * Every environment variable the config file reads, with the value a test sets.
 *
 * @return array<string, string> The value for each variable, keyed by name.
 */
function ssoConfigTestEnvironment(): array
{
    return [
        'AETHER_SSO_ENABLED' => 'true',
        'AETHER_SSO_TENANT_ID' => 'tenant-fixture',
        'AETHER_SSO_IDP_ENTITY_ID' => 'idp-entity-fixture',
        'AETHER_SSO_IDP_SSO_URL' => 'https://idp.example.test/sso',
        'AETHER_SSO_IDP_METADATA_URL' => 'https://idp.example.test/metadata',
        'AETHER_SSO_IDP_X509_CERT' => ' cert-one , ,cert-two ',
        'AETHER_SSO_SP_ENTITY_ID' => 'sp-entity-fixture',
        'AETHER_SSO_SP_ACS_PATH' => '/fixture/acs',
        'AETHER_SSO_ALLOWED_DOMAINS' => 'Example.test, ,uams.example.test',
        'AETHER_SSO_ALLOWED_HOSTS' => 'Apps.example.test, ,portal.example.test',
        'AETHER_SSO_CLAIM_OBJECT_ID' => 'oid-claim',
        'AETHER_SSO_CLAIM_TENANT_ID' => 'tid-claim',
        'AETHER_SSO_CLAIM_PRINCIPAL_NAME' => 'upn-claim',
        'AETHER_SSO_CLAIM_EMAIL' => 'email-claim',
        'AETHER_SSO_CLAIM_FIRST_NAME' => 'given-claim',
        'AETHER_SSO_CLAIM_LAST_NAME' => 'surname-claim',
        'AETHER_SSO_CLAIM_DISPLAY_NAME' => 'display-claim',
        'AETHER_SSO_ALLOW_REGISTRATION' => 'true',
        'AETHER_SSO_DEFAULT_ROLES' => ' editor, ,author',
        'AETHER_SSO_DEFAULT_GROUPS' => 'staff, ',
        'AETHER_SSO_ALLOW_REACTIVATION' => 'true',
        'AETHER_SSO_ALLOW_IDP_INITIATED' => 'true',
        'AETHER_SSO_LOCAL_LOGIN' => 'super',
        'AETHER_SSO_PROVIDER_LABEL' => 'Fixture Provider',
        'AETHER_SSO_BUTTON_LABEL' => 'Fixture sign-in',
        'AETHER_SSO_BUTTON_ICON' => 'custom',
        'AETHER_SSO_BUTTON_ICON_URL' => '/fixture/icon.svg',
        'AETHER_SSO_BUTTON_STYLE' => 'dark',
        'AETHER_SSO_DEBUG' => 'true',
    ];
}

/**
 * Evaluate the package's config file with the given environment variables set,
 * and unset them again afterwards.
 *
 * @param  array<string, string>  $environment  The variables to set while the file is read.
 * @return array<string, mixed> The array the config file returns.
 */
function ssoConfigTestLoad(array $environment): array
{
    // Set each variable where Laravel's env() reads it
    foreach ($environment as $name => $value) {
        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
    }

    try {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2).'/config/aether-sso.php';

        return $config;
    } finally {
        // Leave the process environment as it was found
        foreach (array_keys($environment) as $name) {
            unset($_SERVER[$name], $_ENV[$name]);
        }
    }
}

/**
 * Whether a route belongs to the add-on: its URI sits under the add-on's
 * prefix or its action is an add-on class.
 *
 * @param  RoutingRoute  $route  The route to judge.
 * @return bool True when the route is the add-on's.
 */
function ssoConfigTestIsAddonRoute(RoutingRoute $route): bool
{
    return str_starts_with($route->uri(), 'aether-sso')
        || str_starts_with($route->getActionName(), 'UAMSWeb\\Aether\\Sso\\');
}

it('merges the settings with every switch off and no provider value when no variable is set', function (): void {
    // Expect the merged config to hold exactly the documented defaults
    expect(config('aether-sso'))->toBe([
        'enabled' => false,
        'tenant_id' => null,
        'idp' => [
            'entity_id' => null,
            'sso_url' => null,
            'metadata_url' => null,
            'x509_cert' => [],
        ],
        'sp' => [
            'entity_id' => null,
            'acs_path' => '/aether-sso/acs',
        ],
        'allowed_domains' => [],
        'allowed_hosts' => [],
        'claim_map' => [
            'object_id' => 'http://schemas.microsoft.com/identity/claims/objectidentifier',
            'tenant_id' => 'http://schemas.microsoft.com/identity/claims/tenantid',
            'principal_name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name',
            'email' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress',
            'first_name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname',
            'last_name' => 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname',
            'display_name' => 'http://schemas.microsoft.com/identity/claims/displayname',
        ],
        'allow_registration' => false,
        'default_roles' => [],
        'default_groups' => [],
        'allow_reactivation' => false,
        'allow_idp_initiated' => false,
        'local_login' => 'everyone',
        'provider_label' => 'UAMS',
        'button_label' => null,
        'button_icon' => 'microsoft',
        'button_icon_url' => null,
        'button_style' => 'light',
        'debug' => false,
    ]);
});

it('reads every setting from its environment variable', function (): void {
    // Read the config file with every variable set
    $config = ssoConfigTestLoad(ssoConfigTestEnvironment());

    // Expect each setting to carry its variable's value, lists split and trimmed
    expect($config)->toBe([
        'enabled' => true,
        'tenant_id' => 'tenant-fixture',
        'idp' => [
            'entity_id' => 'idp-entity-fixture',
            'sso_url' => 'https://idp.example.test/sso',
            'metadata_url' => 'https://idp.example.test/metadata',
            'x509_cert' => ['cert-one', 'cert-two'],
        ],
        'sp' => [
            'entity_id' => 'sp-entity-fixture',
            'acs_path' => '/fixture/acs',
        ],
        'allowed_domains' => ['example.test', 'uams.example.test'],
        'allowed_hosts' => ['apps.example.test', 'portal.example.test'],
        'claim_map' => [
            'object_id' => 'oid-claim',
            'tenant_id' => 'tid-claim',
            'principal_name' => 'upn-claim',
            'email' => 'email-claim',
            'first_name' => 'given-claim',
            'last_name' => 'surname-claim',
            'display_name' => 'display-claim',
        ],
        'allow_registration' => true,
        'default_roles' => ['editor', 'author'],
        'default_groups' => ['staff'],
        'allow_reactivation' => true,
        'allow_idp_initiated' => true,
        'local_login' => 'super',
        'provider_label' => 'Fixture Provider',
        'button_label' => 'Fixture sign-in',
        'button_icon' => 'custom',
        'button_icon_url' => '/fixture/icon.svg',
        'button_style' => 'dark',
        'debug' => true,
    ]);
});

it('reads a false flag as false', function (string $value): void {
    // Read the config file with the switch set to an off value
    $config = ssoConfigTestLoad(['AETHER_SSO_ENABLED' => $value]);

    // Expect single sign-on to stay off
    expect($config['enabled'])->toBeFalse();
})->with(['false', '0', '']);

it('registers no route while single sign-on is off', function (): void {
    // Collect the routes the add-on registered
    $addonRoutes = array_filter(Route::getRoutes()->getRoutes(), ssoConfigTestIsAddonRoute(...));

    // Expect none
    expect(config('aether-sso.enabled'))->toBeFalse()
        ->and($addonRoutes)->toBe([]);
});

it('recognizes a route under the add-on prefix, so an empty result means none', function (): void {
    // Register a route at the default sign-in return path
    Route::post('aether-sso/acs', fn (): string => '');
    Route::getRoutes()->refreshNameLookups();

    // Expect the same predicate to find it
    expect(array_filter(Route::getRoutes()->getRoutes(), ssoConfigTestIsAddonRoute(...)))->toHaveCount(1);
});
