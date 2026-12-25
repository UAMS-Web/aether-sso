<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Log;
use LogicException;
use Statamic\Auth\User;
use Statamic\Facades\User as Users;
use UAMSWeb\Aether\Sso\Events\SsoSignedIn;
use UAMSWeb\Aether\Sso\Events\SsoUserCreated;
use UAMSWeb\Aether\Sso\Identity\Identity;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\Roles\RoleAssigner;

/**
 * Completes a validated sign-in: finds or creates the Statamic user, logs
 * them in through Statamic's guard, and announces it.
 *
 * Creating a user writes a record wherever the site stores users, so it
 * happens only when `allow_registration` is on. A deactivated user signs in
 * only when `allow_reactivation` is on, and is reactivated by it. The host can
 * deny any sign-in with an `aether-sso.authenticate` gate.
 */
final readonly class SignInService
{
    /**
     * The user data key that marks a user deactivated, holding when it happened;
     * null, empty or absent means active.
     */
    public const string DEACTIVATED_KEY = 'aether_sso_deactivated_at';

    /**
     * The gate ability a host defines to deny a sign-in. It is called with the
     * matched user, or null on a first sign-in, and the identity; a gate whose
     * user parameter is not nullable is denied for every first sign-in.
     */
    public const string POLICY = 'aether-sso.authenticate';

    /**
     * @param  UserMatcher  $matcher  Finds the user an identity already is.
     * @param  Dispatcher  $events  Receives the sign-in events.
     * @param  Gate  $gate  Holds the host's `aether-sso.authenticate` gate, if any.
     * @param  AuthFactory  $auth  Provides the guard the person is logged in through.
     * @param  Config  $config  Holds the add-on's and Statamic's settings.
     * @param  RoleAssigner  $roles  Gives a created user its roles and groups.
     */
    public function __construct(
        private UserMatcher $matcher,
        private Dispatcher $events,
        private Gate $gate,
        private AuthFactory $auth,
        private Config $config,
        private RoleAssigner $roles,
    ) {}

    /**
     * Sign a person in.
     *
     * @param  Identity  $identity  The validated, normalized identity.
     * @param  string|null  $guard  The guard to log in through; Statamic's Control Panel guard when null.
     * @return User The signed-in user.
     *
     * @throws SignInRefused When this site will not complete the sign-in.
     */
    public function signIn(Identity $identity, ?string $guard = null): User
    {
        // Find the user this identity already is, if any
        $user = $this->matcher->match($identity);

        if (! $user instanceof User) {
            // Refuse a person this site will not create
            if ($this->config->get('aether-sso.allow_registration') !== true) {
                throw SignInRefused::because(SignInRefused::REGISTRATION_CLOSED);
            }

            $email = $identity->email;
            if ($email === null) {
                throw SignInRefused::because(SignInRefused::MISSING_EMAIL);
            }

            // Let the host deny it, then create the user
            $this->authorize(null, $identity);
            $user = $this->create($identity, $email);
        } else {
            // Refuse a deactivated user this site will not reactivate
            if ($this->isDeactivated($user) && $this->config->get('aether-sso.allow_reactivation') !== true) {
                throw SignInRefused::because(SignInRefused::DEACTIVATED);
            }

            // Let the host deny it, then bring the user up to date
            $this->authorize($user, $identity);
            $user = $this->refresh($user, $identity);
        }

        // Log the user in through Statamic's guard, whose login listener records the sign-in time
        $name = $guard ?? $this->config->get('statamic.users.guards.cp');
        $stateful = $this->auth->guard(is_string($name) ? $name : 'web');
        if (! $stateful instanceof StatefulGuard) {
            throw new LogicException('Aether SSO cannot log a user in through a guard that keeps no session.');
        }

        $stateful->login($user);
        $this->events->dispatch(new SsoSignedIn($user, $identity));

        return $user;
    }

    /**
     * Refuse the sign-in when the host's gate denies it.
     *
     * @param  User|null  $user  The matched user, or null on a first sign-in.
     * @param  Identity  $identity  The identity signing in.
     *
     * @throws SignInRefused When the gate denies the sign-in.
     */
    private function authorize(?User $user, Identity $identity): void
    {
        if ($this->gate->has(self::POLICY) && $this->gate->forUser($user)->denies(self::POLICY, [$identity])) {
            throw SignInRefused::because(SignInRefused::DENIED_BY_POLICY);
        }
    }

    /**
     * Create the user for a first sign-in, with no password and the roles the assigner gives it.
     *
     * @param  Identity  $identity  The identity signing in.
     * @param  string  $email  The identity's email.
     * @return User The created user, saved.
     */
    private function create(Identity $identity, string $email): User
    {
        // Make a user of the repository's own class
        $user = Users::make();
        // Both drivers make a subclass of Statamic's base user, so this only narrows the type
        // @pest-mutate-ignore: InstanceOfToTrue
        if (! $user instanceof User) {
            throw new LogicException('The user repository made a user that is not a Statamic user.');
        }

        // Give it the email, the name and the link to the identity, and no password
        $user->email($email);
        if ($identity->displayName !== null) {
            $user->set('name', $identity->displayName);
        }

        $user->set(UserMatcher::OBJECT_ID_KEY, $identity->objectId);

        // Give it its roles and groups, once; a later sign-in never changes them
        $this->roles->assign($user, $identity);
        $user->save();

        $this->events->dispatch(new SsoUserCreated($user, $identity));

        return $user;
    }

    /**
     * Reactivate a user if needed and refresh its name and email from the identity.
     *
     * @param  User  $user  The matched user.
     * @param  Identity  $identity  The identity signing in.
     * @return User The user, saved.
     */
    private function refresh(User $user, Identity $identity): User
    {
        // Clear the mark only where one is set: on the Eloquent driver the key is a column a site may not have added
        if ($this->isDeactivated($user)) {
            $user->set(self::DEACTIVATED_KEY, null);
        }

        // Take the provider's name
        if ($identity->displayName !== null) {
            $user->set('name', $identity->displayName);
        }

        // Take the provider's email when it differs other than in case, unless another user already holds it
        $current = $user->email();
        if ($identity->email !== null && (! is_string($current) || mb_strtolower($current) !== $identity->email)) {
            $holder = Users::findByEmail($identity->email);
            if (! $holder instanceof User) {
                $user->email($identity->email);
            } else {
                Log::warning("Aether SSO: kept a signed-in user's email, because another user holds the one the identity provider sent.", [
                    'user_id' => $user->getAuthIdentifier(),
                    'holder_id' => $holder->getAuthIdentifier(),
                ]);
            }
        }

        $user->save();

        return $user;
    }

    /**
     * Whether a user is marked deactivated.
     *
     * @param  User  $user  The user to read.
     * @return bool True when the mark holds any value but null, an empty string or false.
     */
    private function isDeactivated(User $user): bool
    {
        return ! in_array($user->get(self::DEACTIVATED_KEY), [null, '', false], true);
    }
}
