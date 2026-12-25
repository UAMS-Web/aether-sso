<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Validation\ValidationException;

use function Statamic\trans;

/**
 * Keeps a deactivated user out of every session, whichever way they sign in.
 *
 * Every way into a session ends in the guard's login, which announces `Login`:
 * a password, two-factor, passkey or OAuth sign-in, a password reset and an
 * account activation, and a remembered sign-in. A new sign-in is refused with
 * the message a wrong password gets, so the refusal tells no one more than a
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
     */
    public function __construct(private AuthFactory $auth) {}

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

        // A loaded user is logged out here; the guard holds it, so logging out loads nothing
        if ($event instanceof Authenticated) {
            $guard->logout();

            return;
        }

        // A remembered sign-in happens while the guard loads its user, so it holds one already
        if ($guard->hasUser()) {
            $guard->logout();

            return;
        }

        // A new sign-in: hand the guard the user, which announces Authenticated and logs them out above
        $guard->setUser($event->user);

        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }
}
