Aether SSO signs people in to a Statamic site through the UAMS identity provider, for Control Panel editors and front-end accounts, and creates the Statamic user on first sign-in.

The add-on does not sign anyone in through the identity provider yet. The sign-in protocol and the package that implements it are still to be decided ([#15](https://github.com/UAMS-Web/aether-sso/issues/15)). What it ships around that step: the configuration, the user migration, the rules that match a sign-in to a Statamic user and create one with its roles and groups, the sign-in button on the front end and the Control Panel login page, the handling of deactivated users, and the `local_login` setting that limits password sign-in. While `enabled` is on, the button's route answers 503 until sign-in itself is built. With the defaults, installing it changes nothing about how anyone signs in.

This wiki holds the reference. The [README](https://github.com/UAMS-Web/aether-sso#readme) keeps an overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-sso#installation): add the package to a Statamic install.

## Reference

- [Configuration](Configuration.md): every setting, its environment variable, default and effect.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
