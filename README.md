# Aether SSO

A Statamic add-on that signs people in through the UAMS identity provider, for Control Panel editors and front-end accounts, and creates the Statamic user on first sign-in. It is its own package so a site installs single sign-on only when it needs it. The protocol and the package that implements it are still to be decided (`UAMS-Web/aether-sso#15`); until then the add-on holds no sign-in code.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-sso
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-sso-config
```

A site that stores users with Statamic's Eloquent driver publishes and runs the migrations that add the `entra_object_id` column, where the add-on links a user to their identity, and the `aether_sso_deactivated_at` column, which marks a deactivated user; a site that stores users in files needs no migration:

```bash
php artisan vendor:publish --tag=aether-sso-migrations
php artisan migrate
```

## Configuration

Every setting reads an environment variable, so a site configures single sign-on in its `.env` without publishing the file. The repository holds no identifier, URL or certificate of an identity provider: each site sets its own. The `claim_map` defaults are attribute names, the claim types Microsoft Entra ID releases, not values. With nothing set, single sign-on is off and the add-on registers no route.

| Setting | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `enabled` | `AETHER_SSO_ENABLED` | `false` | Turns single sign-on on. |
| `tenant_id` | `AETHER_SSO_TENANT_ID` | none | The identity provider's tenant identifier. |
| `idp.entity_id` | `AETHER_SSO_IDP_ENTITY_ID` | none | The identity provider's entity identifier. |
| `idp.sso_url` | `AETHER_SSO_IDP_SSO_URL` | none | The URL a sign-in request is sent to. |
| `idp.metadata_url` | `AETHER_SSO_IDP_METADATA_URL` | none | The URL the identity provider publishes its metadata at. |
| `idp.x509_cert` | `AETHER_SSO_IDP_X509_CERT` | none | The identity provider's signing certificates, comma separated; more than one lets a rollover overlap. |
| `sp.entity_id` | `AETHER_SSO_SP_ENTITY_ID` | none | This site's entity identifier, registered with the identity provider. |
| `sp.acs_path` | `AETHER_SSO_SP_ACS_PATH` | `/aether-sso/acs` | The path the identity provider returns a person to after sign-in. |
| `allowed_domains` | `AETHER_SSO_ALLOWED_DOMAINS` | none | The email domains whose people may sign in, comma separated; an empty list allows every domain. |
| `allowed_hosts` | `AETHER_SSO_ALLOWED_HOSTS` | none | The hosts besides this site a person may be sent back to after sign-in, comma separated; a return URL naming any other host goes to the home page. |
| `claim_map.object_id` | `AETHER_SSO_CLAIM_OBJECT_ID` | `http://schemas.microsoft.com/identity/claims/objectidentifier` | The attribute holding the provider's stable identifier for the person. |
| `claim_map.tenant_id` | `AETHER_SSO_CLAIM_TENANT_ID` | `http://schemas.microsoft.com/identity/claims/tenantid` | The attribute holding the person's tenant. |
| `claim_map.principal_name` | `AETHER_SSO_CLAIM_PRINCIPAL_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name` | The attribute holding the user principal name. |
| `claim_map.email` | `AETHER_SSO_CLAIM_EMAIL` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress` | The attribute holding the email; the principal name stands in when it is missing and holds an `@`. |
| `claim_map.first_name` | `AETHER_SSO_CLAIM_FIRST_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname` | The attribute holding the given name. |
| `claim_map.last_name` | `AETHER_SSO_CLAIM_LAST_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname` | The attribute holding the family name. |
| `claim_map.display_name` | `AETHER_SSO_CLAIM_DISPLAY_NAME` | `http://schemas.microsoft.com/identity/claims/displayname` | The attribute holding the display name; first and last name, then the principal name, stand in when it is missing. |
| `allow_registration` | `AETHER_SSO_ALLOW_REGISTRATION` | `false` | Creates a Statamic user on a person's first sign-in. |
| `default_roles` | `AETHER_SSO_DEFAULT_ROLES` | none | The roles a user created by sign-in gets, comma separated; a later sign-in never changes them, and a role granting super access is never assigned. |
| `default_groups` | `AETHER_SSO_DEFAULT_GROUPS` | none | The groups a user created by sign-in is added to, comma separated; a later sign-in never changes them, and a group granting super access is never assigned. |
| `allow_reactivation` | `AETHER_SSO_ALLOW_REACTIVATION` | `false` | Reactivates a deactivated Statamic user who signs in through single sign-on. |
| `allow_idp_initiated` | `AETHER_SSO_ALLOW_IDP_INITIATED` | `false` | Accepts a sign-in the identity provider starts without a request from this site. |
| `local_login` | `AETHER_SSO_LOCAL_LOGIN` | `everyone` | Who may still sign in with a password: `everyone`, `super` (super users only) or `nobody`. |
| `provider_label` | `AETHER_SSO_PROVIDER_LABEL` | `UAMS` | The identity provider's name, which the sign-in button shows as "Sign in with" the name, on the front end and the Control Panel login page. |
| `button_label` | `AETHER_SSO_BUTTON_LABEL` | none | The front-end button's whole label, in place of "Sign in with" and `provider_label`; a template's `label` parameter overrides it. |
| `button_icon` | `AETHER_SSO_BUTTON_ICON` | `microsoft` | The icon beside the label: `microsoft`, `none`, or `custom` for the image at `button_icon_url`. The Control Panel login page shows the Microsoft logo, or the label alone for the others. |
| `button_icon_url` | `AETHER_SSO_BUTTON_ICON_URL` | none | The image a `custom` icon shows: a path on this site or a web URL; anything else shows no icon. |
| `button_style` | `AETHER_SSO_BUTTON_STYLE` | `light` | The front-end button's colors: `light` or `dark`. |
| `debug` | `AETHER_SSO_DEBUG` | `false` | Logs the identity provider's response on a failed sign-in; the log then holds personal data. |

## Sign-in button

While `enabled` is on, the Control Panel login page shows a button for single sign-on beside the password form, which returns the person to the Control Panel. A front-end template places the same button with a tag:

```antlers
{{ sso:login_button redirect="/account" class="my-button" }}
```

`label` replaces the configured label, `redirect` is where the person goes once signed in, and `class` adds classes to the link. A `redirect` off this site is dropped unless its host is in `allowed_hosts`. On the page a refused sign-in returns to, `{{ sso:error }}` shows why it was refused. Both tags render nothing while single sign-on is off, and the button leads to `/sso/login`, which answers 503 until sign-in itself is built (`UAMS-Web/aether-sso#8`).

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
