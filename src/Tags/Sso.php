<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Sso\Button\ButtonStyle;
use UAMSWeb\Aether\Sso\Button\SignInButton;
use UAMSWeb\Aether\Sso\SignIn\RefusalNotice;

/**
 * The `{{ sso:* }}` tags: the sign-in button and the refused-sign-in message.
 */
final class Sso extends Tags
{
    /**
     * The tag's handle in templates.
     *
     * @var string
     */
    protected static $handle = 'sso';

    /**
     * The request attribute that records the button's styles were drawn.
     */
    private const string STYLED = 'aether-sso.button-styled';

    /**
     * The directory holding the tags' Blade views.
     */
    private const string VIEWS = __DIR__.'/../../resources/views';

    /**
     * `{{ sso:login_button }}`: a link that starts a sign-in.
     *
     * Parameters: `label` replaces the configured label, `redirect` is where the
     * person goes once signed in (dropped unless it is a path on this site or an
     * allowed host), and `class` adds classes to the link. Renders nothing while
     * single sign-on is off.
     *
     * @return string The button's markup.
     */
    public function loginButton(): string
    {
        if (config('aether-sso.enabled') !== true) {
            return '';
        }

        // Read the button from the settings and the template's parameters
        $button = SignInButton::configured();
        $class = $this->params->get('class');

        // Draw the styles with the first button of the request only
        $styled = request()->attributes->getBoolean(self::STYLED);
        request()->attributes->set(self::STYLED, true);

        return view()->file(self::VIEWS.'/login-button.blade.php', [
            'url' => $button->url($this->params->get('redirect')),
            'label' => $button->label($this->params->get('label')),
            'iconSvg' => $button->iconSvg(),
            'iconUrl' => $button->iconUrl(),
            'style' => $button->style(),
            'styles' => $styled ? [] : ButtonStyle::cases(),
            'class' => is_string($class) ? trim($class) : '',
        ])->render();
    }

    /**
     * `{{ sso:error }}`: why the last sign-in was refused, for the page the
     * person is sent to. Renders nothing when no sign-in was refused.
     *
     * @return string The message's markup.
     */
    public function error(): string
    {
        $message = RefusalNotice::message(session(RefusalNotice::SESSION_KEY));

        return $message === null ? '' : view()->file(self::VIEWS.'/error.blade.php', ['message' => $message])->render();
    }
}
