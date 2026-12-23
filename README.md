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

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
