# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-12-05: A template repository skips the wiki currency check (#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: Single sign-on is its own add-on (repository setup)

**Decision.** `aether-sso` (package `uams-web/aether-sso`, namespace `UAMSWeb\Aether\Sso`) holds single sign-on for Statamic, as its own add-on rather than part of a site. The repository started from `UAMS-Web/statamic-addon-template` at `1c96701`. It carries no `LICENSE` yet, and `composer.json` has no `license` field.

**Why.** A site installs single sign-on only when it uses it, and the Control Panel and front-end accounts (`UAMS-Web/aether-frontend-users`) share one implementation. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Building sign-in into each site: every site would carry its own copy of the identity-provider handling. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/aether-sso#1`.

## 2026-12-23: Every setting reads the environment, and every default is off

**Decision.** Each setting in `config/aether-sso.php` reads its own `AETHER_SSO_*` environment variable, and the README lists every setting with its variable and default. Nothing is on by default: `enabled`, `allow_registration`, `allow_reactivation`, `allow_idp_initiated` and `debug` are false, the identity-provider and site identifiers are empty, and an empty `allowed_domains` admits no one. `local_login` defaults to `everyone`, so turning single sign-on on locks no one out of their password. Certificates and allowed domains are comma-separated lists, so a certificate rollover can overlap.

**Why.** A site configures single sign-on in its `.env` without publishing the file, and the repository holds no identifier, URL or certificate. A site that installs the add-on and sets nothing changes no one's sign-in.

**Rejected.** Defaulting `allow_registration` to true: a site that turned single sign-on on would create users before deciding who may register. Defaulting `local_login` to `super` or `nobody`: a site whose identity provider is misconfigured would lock out its editors.

**Companion.** `UAMS-Web/aether-sso#4`.

## 2026-12-23: The add-on is MIT licensed, ahead of UAMS legal's decision

**Decision.** `aether-sso` is MIT licensed: a `LICENSE` file with the MIT text, copyright 2026 UAMS Web Services (the `authors` entry in `composer.json`), and `"license": "MIT"` in `composer.json`. The README's License section names it and links the file, and `tests/Unit/ReadmeTest.php` and `tests/Unit/SubmissionReadinessTest.php` pin both.

**Why.** Josh ruled on 2026-12-23 that the Aether add-ons are MIT licensed, and a public package needs a declared license. The file can change if UAMS legal decides otherwise in `UAMS-Web/uams-statamic#261`, which no longer gates this.

**Rejected.** Waiting for UAMS legal before declaring a license.

**Companion.** `UAMS-Web/aether-sso#23`.

## 2026-12-23: A sign-in matches a user by object identifier, then by email, and never moves a link

**Decision.** The identity provider's object identifier is the key a sign-in matches on. It is stored in the user data key `entra_object_id`. A sign-in finds the user holding that identifier first, then the user with the identity's email, compared case-insensitively. A user found by email with no stored identifier is linked on that sign-in. A user found by email who holds a different identifier is refused; its link never moves. Two users holding one identifier block the sign-in and log only the identifier and the count. The attribute names come from the `claim_map` setting, which defaults to the claim types Microsoft Entra ID releases.

An empty `allowed_domains` allows every domain, as `UAMS-Web/aether-sso#6` specifies. This replaces the "admits no one" reading recorded with the settings on the same day, which no code had read.

Sites on Statamic's Eloquent user driver publish a migration adding a unique `entra_object_id` column (`aether-sso-migrations`), because that driver stores each data key in a column.

**Why.** An email can be reassigned to a new person, and the object identifier cannot, so matching on the email alone hands the old account to the new holder. Reading and writing users only through Statamic's user repository keeps the file and Eloquent drivers on one code path.

**Rejected.** Matching by email first: it is the takeover path. Moving the link of a user whose stored identifier differs: it is the same takeover, made permanent. Running the migration automatically: a site storing users in files may have no `users` table.

**Companion.** `UAMS-Web/aether-sso#6`.

## 2026-12-23: A new user gets one default role from config, and sign-in never changes roles again

**Decision.** For the first release a user created by sign-in gets the roles and groups config names, and the shipped default names none. A new user therefore has a front-end identity only, without `access cp`, and editors raise access by hand in the Control Panel (Option A, decided by Josh on `UAMS-Web/aether-sso#5`). Roles are set once, when sign-in creates the user; a later sign-in never adds or removes one. The assigner sits behind a small interface so a mapping from a released claim can replace it. For that later mapping the rule is fixed now: sign-in manages only the roles the mapping names and never removes a role granted by hand, and a person whose claims match nothing keeps hand-granted roles and loses only mapped ones.

**Why.** Option A needs nothing from the identity team, and it cannot grant access the directory did not intend.

**Rejected.** A mapping table from released claims (Option B) and a mapping with pinned overrides (Option C) for the first release: both need the identity team to release a claim first. B, with the rule above, is the intended later direction (`UAMS-Web/aether-sso#28`). Whether sign-in deactivates a person who leaves the directory is not decided here (`UAMS-Web/aether-sso#27`).

**Companion.** `UAMS-Web/aether-sso#5`; the build is `UAMS-Web/aether-sso#11`.

## 2026-12-24: Sign-in deactivates a departed person's user first, and a scheduled directory check follows

**Decision.** When the identity provider reports a departed identity's account as disabled at sign-in, sign-in deactivates the matched Statamic user (Option B, decided by Josh on `UAMS-Web/aether-sso#27`). Later, once the identity team grants directory read access, a scheduled check deactivates linked users who have left (Option C). Two questions are answered on the build tickets, not here: whether deactivation also ends open sessions and stops password sign-in (`UAMS-Web/aether-sso#13`), and whether a later sign-in reactivates the user under `allow_reactivation`. The sign-in trigger depends on what the identity provider sends for a disabled account, which `UAMS-Web/aether-sso#31` establishes before any code is written.

**Why.** Each mechanism covers the other's gap. The sign-in trigger needs nothing from the identity team, and the scheduled check catches a person who simply stops signing in.

**Rejected.**
- Nothing automatic, because access outlives the person until someone notices.
- The scheduled check alone, because it is blocked on directory access and leaves nothing in place meanwhile.
- The sign-in trigger alone, because it never catches a person who stops signing in.

**Companion.** `UAMS-Web/aether-sso#27`; the builds are `UAMS-Web/aether-sso#31` (sign-in trigger), `UAMS-Web/aether-sso#32` (the directory-access request) and `UAMS-Web/aether-sso#33` (the scheduled check).

## 2026-12-25: The Control Panel sign-in button extends Statamic's login controller, and the sign-in route is named before it is built

**Decision.** The add-on binds a subclass of Statamic's Control Panel `LoginController` in its place. The subclass adds one entry for single sign-on to the `providers` list the login page already draws, after any OAuth providers the site configured. It reads that list from the response Statamic's controller built, and a test pins it against Statamic's own providers. The sign-in route is registered now as `GET /sso/login`, named `aether-sso.login`, only while `enabled` is on, with a handler that answers 503 until `UAMS-Web/aether-sso#8` replaces it under the same name and path (decided by Josh on `UAMS-Web/aether-sso#12`).

**Why.** Statamic 6's login page has no slot for another button, and draws a button for each entry in `providers`. Adding an entry reuses that markup and touches one controller method. Naming the route now lets the button ship without waiting on the protocol decision.

**Rejected.**
- Registering a provider in `statamic.oauth.providers`: it sends the sign-in through Statamic's Socialite-based OAuth controller, and turns `statamic.oauth.enabled` on site-wide.
- Shipping only the front-end tags: it leaves the Control Panel without a button.
- Blocking the button on `UAMS-Web/aether-sso#8`: it holds this ticket and `UAMS-Web/aether-sso#13` until the protocol is decided.

**Companion.** `UAMS-Web/aether-sso#12`; the sign-in itself is `UAMS-Web/aether-sso#8`.

## 2026-12-25: `local_login` covers every way in but single sign-on, and a refusal never confirms a password

**Decision.** While `enabled` is on, a user the `local_login` setting does not allow is refused every sign-in except single sign-on: a password, two-factor, passkey or Statamic OAuth sign-in, a password reset, an account activation and a remembered sign-in. One `Login` listener enforces it and lets through only the login `SignInService` makes. With `nobody`, Statamic's password forms are refused before any password is read, with a message linking to the single sign-on route. With `super`, a correct password from a user the setting refuses gets the answer a wrong password gets, through the form's own failure. A host lets a named user through by binding `LocalSignInPolicy`. A value the add-on does not know is read as `super` (decided by Josh on `UAMS-Web/aether-sso#13`).

**Why.** Statamic's guard announces a login only after a password matched, so a refusal with a message of its own would tell someone guessing that the guess was right. One listener closes every door at once, where overriding each controller would leave whichever one was missed. The same reasoning made the deactivated-user refusal from `UAMS-Web/aether-sso#47` fail through the form, since its front-end message differed from a wrong password's.

**Rejected.**
- One listener whose message always points to single sign-on, which confirms a correct password.
- Restricting password sign-ins only, which needs route-name matching and leaves passkeys open.
- Reading an unknown value as `everyone`, which would leave every password working behind a mistyped setting.

**Companion.** `UAMS-Web/aether-sso#13`.
