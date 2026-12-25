<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;

use function Statamic\trans;

/**
 * Turns away a sign-in the guard has already accepted, the way the sign-in
 * form turns away a wrong password.
 *
 * The guard announces a login only after the password matched, so a refusal
 * with a message of its own would tell someone guessing passwords that the
 * guess was right. A password form that handles its own failures, as both of
 * Statamic's do, is asked to fail exactly as it does for a wrong password:
 * the same message, the same event and the same count toward its throttle.
 */
final readonly class RefuseSignIn
{
    /**
     * @param  Request  $request  The request signing in.
     */
    public function __construct(private Request $request) {}

    /**
     * End the session the guard began for a user, and refuse the sign-in.
     *
     * A remembered sign-in, which the guard holds the user for already, ends
     * without an error, since the person asked for nothing.
     *
     * @param  StatefulGuard  $guard  The guard that announced the login.
     * @param  Authenticatable  $user  The user it logged in.
     *
     * @throws ValidationException When a person signed in anew, unless the form fails in its own way.
     */
    public function refuse(StatefulGuard $guard, Authenticatable $user): void
    {
        // A remembered sign-in: log out, and leave the request to go on as a guest
        if ($guard->hasUser()) {
            $guard->logout();

            return;
        }

        // A new sign-in: hand the guard the user so logging out clears the session it began
        $guard->setUser($user);
        if ($guard->hasUser()) {
            $guard->logout();
        }

        // Fail as the form fails a wrong password, where the form knows how
        $route = $this->request->route();
        $controller = $route instanceof Route ? $route->getController() : null;
        if (is_object($controller) && method_exists($controller, 'failAuthentication')) {
            $request = $this->request;
            (fn () => $this->failAuthentication($request, $user))->call($controller);
        }

        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }
}
