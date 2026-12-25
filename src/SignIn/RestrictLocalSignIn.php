<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Validation\ValidationException;
use Statamic\Contracts\Auth\User;

/**
 * Keeps everyone the `local_login` setting does not allow from signing in any
 * way but single sign-on.
 *
 * Every way into a session ends in the guard's login, which announces `Login`:
 * a password, two-factor, passkey or OAuth sign-in, a password reset, an
 * account activation and a remembered sign-in. Only single sign-on's own login,
 * marked by `SingleSignOnLogin`, is let through without asking the policy. A
 * refused sign-in fails as a wrong password does (`RefuseSignIn`); with
 * `nobody`, `RefusePasswordForms` has already refused the password forms with a
 * link to single sign-on before any password was read.
 *
 * A session opened before the setting changed, and not remembered, runs until
 * it ends.
 */
final readonly class RestrictLocalSignIn
{
    /**
     * @param  AuthFactory  $auth  Provides the guard that announced the login.
     * @param  LocalSignInPolicy  $policy  Decides who may sign in this way.
     * @param  SingleSignOnLogin  $singleSignOn  Marks single sign-on's own login.
     * @param  RefuseSignIn  $refusal  Turns the sign-in away.
     */
    public function __construct(
        private AuthFactory $auth,
        private LocalSignInPolicy $policy,
        private SingleSignOnLogin $singleSignOn,
        private RefuseSignIn $refusal,
    ) {}

    /**
     * Refuse a login the setting does not allow.
     *
     * @param  Login  $event  The guard's announcement.
     *
     * @throws ValidationException When a person signs in anew and is refused.
     */
    public function handle(Login $event): void
    {
        // Let single sign-on through, and anyone the setting allows
        $setting = LocalLogin::enforced();
        if ($setting === LocalLogin::Everyone || $this->singleSignOn->active() || ! $event->user instanceof User || $this->policy->allows($event->user, $setting)) {
            return;
        }

        // Only a guard that keeps a session announces a login
        $guard = $this->auth->guard($event->guard);
        if ($guard instanceof StatefulGuard) {
            $this->refusal->refuse($guard, $event->user);
        }
    }
}
