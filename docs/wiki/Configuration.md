The add-on's settings, which Statamic merges into the application's config under `aether-sso`. Every setting reads an environment variable, so a site configures single sign-on in its `.env` without publishing the file. To publish it to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-sso-config
```

The repository holds no identifier, URL or certificate of an identity provider: each site sets its own. The `claim_map` defaults are attribute names, the claim types Microsoft Entra ID releases, not values. With nothing set, single sign-on is off and the add-on registers no route.

**Note:** the add-on does not yet sign anyone in through the identity provider.

**Takes effect** says whether a setting works in this release. **Now**: it does. **With sign-in**: the code that reads it runs only once sign-in through the identity provider is built ([#15](https://github.com/UAMS-Web/aether-sso/issues/15), [#8](https://github.com/UAMS-Web/aether-sso/issues/8)). **Read by nothing**: no code in this release reads it.

The add-on registers its `/sso/login` route only when `enabled` is on, so after changing `enabled`, rebuild the configuration and route caches (`php artisan config:cache` and `php artisan route:cache`), or clear them with `php artisan config:clear` and `php artisan route:clear`.

| Setting | Environment variable | Default | Takes effect | Effect |
| --- | --- | --- | --- | --- |
| `enabled` | `AETHER_SSO_ENABLED` | `false` | Now | Turns single sign-on on. |
| `tenant_id` | `AETHER_SSO_TENANT_ID` | none | With sign-in | The identity provider's tenant identifier. |
| `idp.entity_id` | `AETHER_SSO_IDP_ENTITY_ID` | none | Read by nothing | The identity provider's entity identifier. |
| `idp.sso_url` | `AETHER_SSO_IDP_SSO_URL` | none | Read by nothing | The URL a sign-in request is sent to. |
| `idp.metadata_url` | `AETHER_SSO_IDP_METADATA_URL` | none | Read by nothing | The URL the identity provider publishes its metadata at. |
| `idp.x509_cert` | `AETHER_SSO_IDP_X509_CERT` | none | Read by nothing | The identity provider's signing certificates, comma separated; more than one lets a rollover overlap. |
| `sp.entity_id` | `AETHER_SSO_SP_ENTITY_ID` | none | Read by nothing | This site's entity identifier, registered with the identity provider. |
| `sp.acs_path` | `AETHER_SSO_SP_ACS_PATH` | `/aether-sso/acs` | Read by nothing | The path the identity provider returns a person to after sign-in. |
| `allowed_domains` | `AETHER_SSO_ALLOWED_DOMAINS` | none | With sign-in | The email domains whose people may sign in, comma separated; an empty list allows every domain. |
| `allowed_hosts` | `AETHER_SSO_ALLOWED_HOSTS` | none | Now | The hosts besides this site a person may be sent back to after sign-in, comma separated; a return URL naming any other host goes to the home page. |
| `claim_map.object_id` | `AETHER_SSO_CLAIM_OBJECT_ID` | `http://schemas.microsoft.com/identity/claims/objectidentifier` | With sign-in | The attribute holding the provider's stable identifier for the person. |
| `claim_map.tenant_id` | `AETHER_SSO_CLAIM_TENANT_ID` | `http://schemas.microsoft.com/identity/claims/tenantid` | With sign-in | The attribute holding the person's tenant. |
| `claim_map.principal_name` | `AETHER_SSO_CLAIM_PRINCIPAL_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name` | With sign-in | The attribute holding the user principal name. |
| `claim_map.email` | `AETHER_SSO_CLAIM_EMAIL` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress` | With sign-in | The attribute holding the email; the principal name stands in when it is missing and holds an `@`. |
| `claim_map.first_name` | `AETHER_SSO_CLAIM_FIRST_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname` | With sign-in | The attribute holding the given name. |
| `claim_map.last_name` | `AETHER_SSO_CLAIM_LAST_NAME` | `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname` | With sign-in | The attribute holding the family name. |
| `claim_map.display_name` | `AETHER_SSO_CLAIM_DISPLAY_NAME` | `http://schemas.microsoft.com/identity/claims/displayname` | With sign-in | The attribute holding the display name; first and last name, then the principal name, stand in when it is missing. |
| `allow_registration` | `AETHER_SSO_ALLOW_REGISTRATION` | `false` | With sign-in | Creates a Statamic user on a person's first sign-in. |
| `default_roles` | `AETHER_SSO_DEFAULT_ROLES` | none | With sign-in | The roles a user created by sign-in gets, comma separated; a later sign-in never changes them, and a role granting super access is never assigned. |
| `default_groups` | `AETHER_SSO_DEFAULT_GROUPS` | none | With sign-in | The groups a user created by sign-in is added to, comma separated; a later sign-in never changes them, and a group granting super access is never assigned. |
| `allow_reactivation` | `AETHER_SSO_ALLOW_REACTIVATION` | `false` | With sign-in | Reactivates a deactivated Statamic user who signs in through single sign-on; see [Deactivated users](#deactivated-users). |
| `allow_idp_initiated` | `AETHER_SSO_ALLOW_IDP_INITIATED` | `false` | Read by nothing | Accepts a sign-in the identity provider starts without a request from this site. |
| `local_login` | `AETHER_SSO_LOCAL_LOGIN` | `everyone` | Now | Who may still sign in any way but single sign-on, while `enabled` is on: `everyone`, `super` (super users only) or `nobody`. Any other value is read as `super`. See [Password sign-in](#password-sign-in). |
| `provider_label` | `AETHER_SSO_PROVIDER_LABEL` | `UAMS` | Now | The identity provider's name, which the sign-in button shows as "Sign in with" the name, on the front end and the Control Panel login page. |
| `button_label` | `AETHER_SSO_BUTTON_LABEL` | none | Now | The front-end button's whole label, in place of "Sign in with" and `provider_label`; a template's `label` parameter overrides it. |
| `button_icon` | `AETHER_SSO_BUTTON_ICON` | `microsoft` | Now | The icon beside the label: `microsoft`, `none`, or `custom` for the image at `button_icon_url`. The Control Panel login page shows the Microsoft logo, or the label alone for the others. |
| `button_icon_url` | `AETHER_SSO_BUTTON_ICON_URL` | none | Now | The image a `custom` icon shows: a path on this site or a web URL; anything else shows no icon. |
| `button_style` | `AETHER_SSO_BUTTON_STYLE` | `light` | Now | The front-end button's colors: `light` or `dark`. |
| `debug` | `AETHER_SSO_DEBUG` | `false` | Read by nothing | Logs the identity provider's response on a failed sign-in; the log then holds personal data. |

## Example

```dotenv
AETHER_SSO_ENABLED=true
AETHER_SSO_ALLOWED_DOMAINS=uams.edu
AETHER_SSO_LOCAL_LOGIN=super
```

## User storage

A site that stores users with Statamic's Eloquent driver publishes and runs the migrations that add the `entra_object_id` column, where the add-on links a user to their identity, and the `aether_sso_deactivated_at` column, which marks a deactivated user; a site that stores users in files needs no migration:

```bash
php artisan vendor:publish --tag=aether-sso-migrations
php artisan migrate
```

## Sign-in button

While `enabled` is on, the add-on draws a button that starts a single sign-on, in two places:

- **The Control Panel login page**, beside the password form. It sits in the row where Statamic shows its own OAuth providers, after any the site configured, and returns the person to the Control Panel. It shows the Microsoft logo, or `provider_label` as text when `button_icon` is not `microsoft`; either way its accessible name is "Sign in with" and `provider_label`.
- **A front-end template**, with the `{{ sso:login_button }}` tag:

```antlers
{{ sso:login_button redirect="/account" label="Staff sign-in" class="my-button" }}
```

| Parameter | Effect |
| --- | --- |
| `label` | Replaces the label `button_label` or `provider_label` gives. |
| `redirect` | Where the person goes once signed in. A path on this site is kept, and so is a URL whose host is in `allowed_hosts`; anything else is dropped, so the button never carries a destination the site would refuse. |
| `class` | Classes added to the link, after the add-on's own. |

The button is a link, so it takes keyboard focus and opens with Enter, and when focused from the keyboard it shows a black ring inside a white one, so the focus is visible on a light page and a dark one. Its `light` and `dark` styles both pass WCAG AA contrast for text (4.5:1), which a test checks. The first button on a page carries a small style block, and later ones reuse it.

On the page a refused sign-in returns to, `{{ sso:error }}` shows why it was refused, in a `role="alert"` block with the class `aether-sso-error`: no account yet, no email shared by the identity provider, a deactivated account, or a site rule. It renders nothing when no sign-in was refused, which is always the case until sign-in is built.

Both tags render nothing while single sign-on is off. The button leads to `/sso/login` (the route `aether-sso.login`), which the add-on registers only while `enabled` is on, and which answers 503 until sign-in itself is built ([#8](https://github.com/UAMS-Web/aether-sso/issues/8)).

## Deactivated users

A user whose `aether_sso_deactivated_at` holds a value is deactivated, and is kept out of the site whichever way they sign in. Nothing in this release sets the value; the site does.

- A password sign-in, on the Control Panel or the front end, is refused with the message a wrong password gets, so the refusal tells no one more than a failed sign-in would. While `local_login` is `nobody`, a password form instead answers with that setting's message, before it reads the account. So is any other sign-in that ends in Laravel's guard, such as two-factor, a passkey or a remembered sign-in.
- A session opened before the user was deactivated ends the next time the site reads who is signed in, which every Control Panel request does.
- A password reset or an account activation sets the new password and signs no one in, showing the message a failed sign-in gets, so the next sign-in is refused like any other.
- Once sign-in is built, a single sign-on is refused too, unless `allow_reactivation` is on, in which case it clears the mark and signs the user in.

Clearing `aether_sso_deactivated_at` lets the user sign in again.

## Password sign-in

While `enabled` is on, `local_login` decides who may still sign in any way but single sign-on:

- `everyone` changes nothing.
- `super` lets super users sign in with a password, a passkey or Statamic's OAuth, and turns everyone else away. A refused password gets the answer a wrong password gets, so a refusal never confirms that a password was right; the single sign-on button sits beside the form.
- `nobody` refuses the Control Panel and front-end password forms, a password reset and an account activation before any password is read, with a message that names the address of `/sso/login`, and turns away every other way in with the answer a wrong password gets.

A password reset or an account activation signs no one in that the setting refuses. A remembered sign-in made before the setting changed ends, and a session open at the time runs until it ends. Single sign-on itself is never refused by this setting.

To let a named user through, bind your own `UAMSWeb\Aether\Sso\SignIn\LocalSignInPolicy` in a service provider's `register()`. While the setting is `super` or `nobody`, its `allows($user, $setting)` decides who gets through; wrap `DefaultLocalSignInPolicy` to keep the setting's rules for everyone else.

### Recovery

Before restricting password sign-in, confirm someone can still get in without the identity provider:

```bash
php please aether-sso:local-login admin@example.edu
```

It prints the setting in force and whether that user can sign in with a password, and exits non-zero when they cannot. A deactivated user is reported as deactivated and unable to sign in, whatever the setting. It runs on the server, so only someone with access to the site's configuration can use it.

When the identity provider is down, set `AETHER_SSO_LOCAL_LOGIN=super` (or `everyone`) in the site's environment and run `php artisan config:clear`, then sign in with a password. Turning `enabled` off and clearing the configuration and route caches has the same effect on password sign-in, and also hides the single sign-on button.
