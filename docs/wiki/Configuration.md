The add-on's settings, which Statamic merges into the application's config under `aether-sso`. Every setting reads an environment variable, so a site configures single sign-on in its `.env` without publishing the file. To publish it to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-sso-config
```

The repository holds no identifier, URL or certificate of an identity provider: each site sets its own. The `claim_map` defaults are attribute names, the claim types Microsoft Entra ID releases, not values. With nothing set, single sign-on is off and the add-on registers no route.

**Note:** the add-on holds no sign-in code yet ([#15](https://github.com/UAMS-Web/aether-sso/issues/15)), so most of these settings name what later releases read.

| Setting | Environment variable | Default | Effect |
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
| `allow_reactivation` | `AETHER_SSO_ALLOW_REACTIVATION` | `false` | Reactivates a deactivated Statamic user who signs in through single sign-on; see [Deactivated users](#deactivated-users). |
| `allow_idp_initiated` | `AETHER_SSO_ALLOW_IDP_INITIATED` | `false` | Accepts a sign-in the identity provider starts without a request from this site. |
| `local_login` | `AETHER_SSO_LOCAL_LOGIN` | `everyone` | Who may still sign in with a password: `everyone`, `super` (super users only) or `nobody`. |
| `debug` | `AETHER_SSO_DEBUG` | `false` | Logs the identity provider's response on a failed sign-in; the log then holds personal data. |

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

## Deactivated users

A user whose `aether_sso_deactivated_at` holds a value is deactivated, and is kept out of the site whichever way they sign in:

- A password sign-in, on the Control Panel or the front end, is refused with the message a wrong password gets, so the refusal tells no one more than a failed sign-in would. So is any other sign-in that ends in Laravel's guard, such as two-factor, a passkey or a remembered sign-in.
- A session opened before the user was deactivated ends the next time the site reads who is signed in, which every Control Panel request does.
- A password reset or an account activation sets the new password and signs no one in, so the next sign-in is refused like any other.
- A single sign-on is refused too, unless `allow_reactivation` is on, in which case it clears the mark and signs the user in.

Clearing `aether_sso_deactivated_at` lets the user sign in again.
