<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Aether SSO configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle, so `config('aether-sso.enabled')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-sso-config
|
| Every setting reads an environment variable, so a site configures single
| sign-on in its `.env` without publishing this file. No value belongs in
| this repository: the identity provider's identifiers, URLs and certificates
| are each site's own, and every default here is empty or off.
|
| The add-on holds no sign-in code yet (the protocol decision is
| UAMS-Web/aether-sso#15), so these settings name what later slices read.
|
*/

return [

    // Whether single sign-on is on. Off, the add-on's sign-in route answers
    // 404, no sign-in button is drawn, and nothing changes about how anyone
    // signs in.
    'enabled' => (bool) env('AETHER_SSO_ENABLED', false),

    // The identity provider's tenant identifier.
    'tenant_id' => env('AETHER_SSO_TENANT_ID'),

    // The identity provider this site trusts.
    'idp' => [

        // The provider's entity identifier, as its metadata states it.
        'entity_id' => env('AETHER_SSO_IDP_ENTITY_ID'),

        // The URL a sign-in request is sent to.
        'sso_url' => env('AETHER_SSO_IDP_SSO_URL'),

        // The URL the provider publishes its metadata at.
        'metadata_url' => env('AETHER_SSO_IDP_METADATA_URL'),

        // The provider's signing certificates, comma separated in the
        // environment variable. More than one lets a certificate rollover
        // overlap: a response signed by any of them is accepted.
        'x509_cert' => array_values(array_filter(
            array_map(trim(...), explode(',', (string) env('AETHER_SSO_IDP_X509_CERT', ''))),
            static fn (string $cert): bool => $cert !== '',
        )),

    ],

    // This site, as the identity provider knows it.
    'sp' => [

        // This site's entity identifier, registered with the provider.
        'entity_id' => env('AETHER_SSO_SP_ENTITY_ID'),

        // The path on this site the provider returns the person to after
        // sign-in, registered with the provider.
        'acs_path' => env('AETHER_SSO_SP_ACS_PATH', '/aether-sso/acs'),

    ],

    // The email domains whose people may sign in, comma separated in the
    // environment variable. An empty list allows every domain.
    'allowed_domains' => array_values(array_filter(
        array_map(static fn (string $domain): string => strtolower(trim($domain)), explode(',', (string) env('AETHER_SSO_ALLOWED_DOMAINS', ''))),
        static fn (string $domain): bool => $domain !== '',
    )),

    // The hosts a person may be sent back to after sign-in besides this site,
    // comma separated in the environment variable. A return path on this site
    // is always allowed; an absolute URL naming any other host sends the
    // person to the home page instead.
    'allowed_hosts' => array_values(array_filter(
        array_map(static fn (string $host): string => strtolower(trim($host)), explode(',', (string) env('AETHER_SSO_ALLOWED_HOSTS', ''))),
        static fn (string $host): bool => $host !== '',
    )),

    // The attribute name the identity provider releases each field under.
    // The defaults are the claim types Microsoft Entra ID releases in a SAML
    // assertion; a provider configured otherwise is mapped here, not in code.
    'claim_map' => [

        // The provider's stable identifier for the person.
        'object_id' => env('AETHER_SSO_CLAIM_OBJECT_ID', 'http://schemas.microsoft.com/identity/claims/objectidentifier'),

        // The tenant the person belongs to.
        'tenant_id' => env('AETHER_SSO_CLAIM_TENANT_ID', 'http://schemas.microsoft.com/identity/claims/tenantid'),

        // The person's user principal name.
        'principal_name' => env('AETHER_SSO_CLAIM_PRINCIPAL_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name'),

        // The person's email.
        'email' => env('AETHER_SSO_CLAIM_EMAIL', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress'),

        // The person's given name.
        'first_name' => env('AETHER_SSO_CLAIM_FIRST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname'),

        // The person's family name.
        'last_name' => env('AETHER_SSO_CLAIM_LAST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname'),

        // The name to show for the person.
        'display_name' => env('AETHER_SSO_CLAIM_DISPLAY_NAME', 'http://schemas.microsoft.com/identity/claims/displayname'),

    ],

    // Whether a person with no Statamic user yet gets one on first sign-in.
    'allow_registration' => (bool) env('AETHER_SSO_ALLOW_REGISTRATION', false),

    // The role handles a user created by sign-in gets, comma separated in the
    // environment variable. Empty by default, so a new user has no Control
    // Panel access until an editor grants it. A role that grants super access
    // is never assigned.
    'default_roles' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('AETHER_SSO_DEFAULT_ROLES', ''))),
        static fn (string $role): bool => $role !== '',
    )),

    // The group handles a user created by sign-in is added to, comma separated
    // in the environment variable. Empty by default.
    'default_groups' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('AETHER_SSO_DEFAULT_GROUPS', ''))),
        static fn (string $group): bool => $group !== '',
    )),

    // Whether signing in reactivates a Statamic user that was deactivated.
    'allow_reactivation' => (bool) env('AETHER_SSO_ALLOW_REACTIVATION', false),

    // Whether a sign-in the provider starts, with no request from this site,
    // is accepted.
    'allow_idp_initiated' => (bool) env('AETHER_SSO_ALLOW_IDP_INITIATED', false),

    // Who may still sign in with a password once single sign-on is on:
    // `everyone`, `super` (super users only) or `nobody`.
    'local_login' => env('AETHER_SSO_LOCAL_LOGIN', 'everyone'),

    // The identity provider's name, which the sign-in button shows as
    // "Sign in with <name>", on the front end and the Control Panel login page.
    'provider_label' => env('AETHER_SSO_PROVIDER_LABEL', 'UAMS'),

    // The front-end sign-in button's whole label, in place of "Sign in with
    // <provider_label>". A template's `label` parameter overrides it.
    'button_label' => env('AETHER_SSO_BUTTON_LABEL'),

    // The icon beside the button's label: `microsoft` (Microsoft's logo),
    // `none`, or `custom` (the image at `button_icon_url`). The Control Panel
    // login page shows Microsoft's logo, or the label alone for the others.
    'button_icon' => env('AETHER_SSO_BUTTON_ICON', 'microsoft'),

    // The image a `custom` icon shows: a path on this site or a web URL.
    'button_icon_url' => env('AETHER_SSO_BUTTON_ICON_URL'),

    // The front-end button's colors: `light` or `dark`.
    'button_style' => env('AETHER_SSO_BUTTON_STYLE', 'light'),

    // Whether failed sign-ins log the provider's response in detail. Leave
    // off in production: the log then holds personal data.
    'debug' => (bool) env('AETHER_SSO_DEBUG', false),

];
