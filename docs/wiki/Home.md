Aether SSO signs people in to a Statamic site through the UAMS identity provider, for Control Panel editors and front-end accounts, and creates the Statamic user on first sign-in.

The add-on does not sign anyone in yet. The sign-in protocol and the package that implements it are still to be decided ([#15](https://github.com/UAMS-Web/aether-sso/issues/15)), so this release ships the configuration, the user migration and the rules that match a sign-in to a Statamic user, and registers no route. With the defaults, installing it changes nothing about how anyone signs in.

This wiki holds the reference. The [README](https://github.com/UAMS-Web/aether-sso#readme) keeps an overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-sso#installation): add the package to a Statamic install.

## Reference

- [Configuration](Configuration.md): every setting, its environment variable, default and effect.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
