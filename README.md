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

## Configuration

Every setting reads an environment variable, so a site configures single sign-on in its `.env` without publishing the file. The repository holds no identifier, URL or certificate: each site sets its own. With nothing set, single sign-on is off and the add-on registers no route.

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
| `allowed_domains` | `AETHER_SSO_ALLOWED_DOMAINS` | none | The email domains whose people may sign in, comma separated; an empty list admits no one. |
| `allow_registration` | `AETHER_SSO_ALLOW_REGISTRATION` | `false` | Creates a Statamic user on a person's first sign-in. |
| `allow_reactivation` | `AETHER_SSO_ALLOW_REACTIVATION` | `false` | Reactivates a deactivated Statamic user who signs in. |
| `allow_idp_initiated` | `AETHER_SSO_ALLOW_IDP_INITIATED` | `false` | Accepts a sign-in the identity provider starts without a request from this site. |
| `local_login` | `AETHER_SSO_LOCAL_LOGIN` | `everyone` | Who may still sign in with a password: `everyone`, `super` (super users only) or `nobody`. |
| `debug` | `AETHER_SSO_DEBUG` | `false` | Logs the identity provider's response on a failed sign-in; the log then holds personal data. |

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
