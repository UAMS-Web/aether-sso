<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a deactivated user out of every session, whichever way they sign in.
 *
 * Every way into a session ends in the guard's login, which announces `Login`:
 * a password, two-factor, passkey or OAuth sign-in, a password reset and an
 * account activation, and a remembered sign-in. A new sign-in fails as a wrong
 * password does (`RefuseSignIn`), so the refusal tells no one more than a
 * failed sign-in would. A session opened before the user was deactivated ends
 * when the guard next loads its user, which announces `Authenticated`.
 *
 * Single sign-on never reaches either: `SignInService` refuses a deactivated
 * user, or clears the mark before logging them in when `allow_reactivation` is on.
 */
final readonly class EndDeactivatedSessions
{
    /**
     * @param  AuthFactory  $auth  Provides the guard that announced the event.
     * @param  RefuseSignIn  $refusal  Turns a new sign-in away.
     */
    public function __construct(private AuthFactory $auth, private RefuseSignIn $refusal) {}

    /**
     * Log a deactivated user out, and refuse a new sign-in.
     *
     * @param  Authenticated|Login  $event  The guard's announcement.
     *
     * @throws ValidationException When a deactivated user signs in anew.
     */
    public function handle(Authenticated|Login $event): void
    {
        if (! Deactivation::marks($event->user)) {
            return;
        }

        // Only a guard that keeps a session announces these events
        $guard = $this->auth->guard($event->guard);
        if (! $guard instanceof StatefulGuard) {
            return;
        }

        // The guard holds the user it loaded, or a remembered sign-in it is loading, so logging out loads nothing
        if ($guard->hasUser()) {
            $guard->logout();

            return;
        }

        // A new sign-in: end the session it began, and fail as a wrong password does
        $this->refusal->refuse($guard, $event->user);
    }
}
