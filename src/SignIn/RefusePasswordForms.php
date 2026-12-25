<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\User;
use Statamic\Http\Controllers\ActivateAccountController;
use Statamic\Http\Controllers\CP\Auth\LoginController as ControlPanelLoginController;
use Statamic\Http\Controllers\CP\Auth\ResetPasswordController as ControlPanelResetPasswordController;
use Statamic\Http\Controllers\ResetPasswordController;
use Statamic\Http\Controllers\User\LoginController;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\Sso\Button\SignInButton;

/**
 * With `local_login` set to `nobody`, refuses Statamic's password forms before
 * any password is read, and points the person to single sign-on.
 *
 * Refusing before the password is checked tells no one whether a password was
 * right. A user the host's `LocalSignInPolicy` lets through goes on to the form
 * as usual. Every other way in is refused by `RestrictLocalSignIn`, so a form
 * missing from this list is still closed, with the message a wrong password gets.
 */
final readonly class RefusePasswordForms
{
    /**
     * The password forms, as the controller actions Statamic 6 routes them to.
     *
     * @var list<string>
     */
    public const array ACTIONS = [
        ControlPanelLoginController::class.'@login',
        LoginController::class.'@login',
        ControlPanelResetPasswordController::class.'@reset',
        ResetPasswordController::class.'@reset',
        ActivateAccountController::class.'@reset',
    ];

    /**
     * @param  LocalSignInPolicy  $policy  Decides who may still use a password.
     */
    public function __construct(private LocalSignInPolicy $policy) {}

    /**
     * Refuse a password form, unless the person may still use one.
     *
     * @param  Request  $request  The form's submission.
     * @param  Closure(Request): Response  $next  The form.
     * @return Response The form's response.
     *
     * @throws ValidationException When the form is refused.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Leave every other route, and every other setting, to the form
        $route = $request->route();
        if (LocalLogin::enforced() !== LocalLogin::Nobody || ! $route instanceof RouteDefinition || ! in_array($route->getActionName(), self::ACTIONS, true)) {
            return $next($request);
        }

        // Let through a user the host's policy names
        $email = $request->input('email');
        $user = is_string($email) && $email !== '' ? User::findByEmail($email) : null;
        if ($user !== null && $this->policy->allows($user, LocalLogin::Nobody)) {
            return $next($request);
        }

        throw ValidationException::withMessages([
            'email' => [self::message()],
        ]);
    }

    /**
     * The message a refused form shows, naming the single sign-on route.
     *
     * @return string The message.
     */
    public static function message(): string
    {
        $message = 'This site signs you in through single sign-on, not a password.';

        return Route::has(SignInButton::ROUTE) ? $message.' Sign in at '.route(SignInButton::ROUTE) : $message;
    }
}
