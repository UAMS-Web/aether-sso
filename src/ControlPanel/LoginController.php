<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\ControlPanel;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Inertia\Response;
use Statamic\Facades\URL;
use Statamic\Http\Controllers\CP\Auth\LoginController as StatamicLoginController;
use UAMSWeb\Aether\Sso\Button\SignInButton;

/**
 * Statamic's Control Panel login controller, with a single sign-on button on
 * the login page.
 *
 * Statamic's login page draws a button for each entry in its `providers` list,
 * and fills that list only from its own OAuth providers. This subclass, which
 * the service provider binds in Statamic's place, adds one entry that leads to
 * the add-on's sign-in route. The password form and any OAuth providers the
 * site configured are left as Statamic shows them (UAMS-Web/aether-sso#12).
 */
class LoginController extends StatamicLoginController
{
    /**
     * Show the login page, with the single sign-on button while it is on.
     *
     * @param  Request  $request  The request for the login page.
     * @return Response The login page.
     */
    #[\Override]
    public function showLoginForm(Request $request): Response
    {
        /** @var Response $page */
        $page = parent::showLoginForm($request);

        if (config('aether-sso.enabled') !== true) {
            return $page;
        }

        // Keep the providers Statamic listed, and add the sign-in button after them
        return $page->with('oauthEnabled', true)->with('providers', [
            ...self::listedProviders($page),
            $this->signInProvider(SignInButton::configured()),
        ]);
    }

    /**
     * The providers Statamic's controller put on the page.
     *
     * Inertia offers no reader for a response's props, so the list is read
     * from the response itself; a test pins it against Statamic's own OAuth
     * providers, so a change to that shape fails the suite.
     *
     * @param  Response  $page  The page Statamic's controller built.
     * @return array<mixed> The providers listed, empty when Statamic's OAuth is off.
     */
    private static function listedProviders(Response $page): array
    {
        /** @var array<string, mixed> $props */
        $props = (fn (): array => $this->props)->call($page);
        $providers = $props['providers'];

        // Statamic lists its providers as a collection, or an empty array when its OAuth is off.
        // The cast cannot be killed: Statamic passes an array only when it is empty, which is already an array.
        // @pest-mutate-ignore: RemoveArrayCast
        return $providers instanceof Arrayable ? $providers->toArray() : (array) $providers;
    }

    /**
     * The login page's entry for single sign-on.
     *
     * @param  SignInButton  $button  The configured button.
     * @return array{name: string, label: string, icon: ?string, url: string} The entry, which returns the person to the Control Panel.
     */
    private function signInProvider(SignInButton $button): array
    {
        return [
            'name' => 'aether-sso',
            'label' => $button->providerLabel(),
            'icon' => $button->iconSvg(),
            'url' => $button->url($this->controlPanelPath()),
        ];
    }

    /**
     * The path of the Control Panel's dashboard.
     *
     * @return string The path, such as `/cp`.
     */
    private function controlPanelPath(): string
    {
        return URL::makeRelative(route('statamic.cp.index'));
    }
}
