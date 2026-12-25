<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso;

use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Login;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Statamic\Http\Controllers\CP\Auth\LoginController as StatamicLoginController;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\Sso\ControlPanel\LoginController;
use UAMSWeb\Aether\Sso\Roles\DefaultRoleAssigner;
use UAMSWeb\Aether\Sso\Roles\RoleAssigner;
use UAMSWeb\Aether\Sso\SignIn\DefaultLocalSignInPolicy;
use UAMSWeb\Aether\Sso\SignIn\EndDeactivatedSessions;
use UAMSWeb\Aether\Sso\SignIn\LocalSignInPolicy;
use UAMSWeb\Aether\Sso\SignIn\RefusePasswordForms;
use UAMSWeb\Aether\Sso\SignIn\RestrictLocalSignIn;
use UAMSWeb\Aether\Sso\SignIn\SingleSignOnLogin;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Bind the default role assigner and password sign-in policy, unless the
     * host bound its own first, and put the add-on's login controller in place
     * of Statamic's.
     */
    #[\Override]
    public function register(): void
    {
        $this->app->bindIf(RoleAssigner::class, DefaultRoleAssigner::class);
        $this->app->bindIf(LocalSignInPolicy::class, DefaultLocalSignInPolicy::class);
        $this->app->scoped(SingleSignOnLogin::class);

        // Draw the sign-in button on the Control Panel login page
        $this->app->bind(StatamicLoginController::class, LoginController::class);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Offer the users-table migration to sites on Statamic's Eloquent user driver
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'aether-sso-migrations');

        // Keep a deactivated user out of every session
        Event::listen([Authenticated::class, Login::class], EndDeactivatedSessions::class);

        // Keep everyone `local_login` does not allow to single sign-on
        Event::listen(Login::class, RestrictLocalSignIn::class);

        // Refuse the password forms before reading a password when `local_login` is `nobody`, on the Control Panel and the front end;
        // a front-end entry naming a middleware class rather than a group gets an unused group of that name, which nothing reads
        $router = $this->app->make(Router::class);
        foreach (['statamic.cp', ...(array) config('statamic.routes.middleware', 'web')] as $group) {
            if (is_string($group)) {
                $router->pushMiddlewareToGroup($group, RefusePasswordForms::class);
            }
        }
    }
}
