<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Button;

use UAMSWeb\Aether\Sso\SignIn\ReturnPathValidator;

/**
 * What the sign-in button shows and where it leads, read from the add-on's
 * settings.
 *
 * The front-end tag and the Control Panel login page both draw it, so a site
 * configures the label, icon and style once.
 */
final readonly class SignInButton
{
    /**
     * The name of the route that starts a sign-in.
     */
    public const string ROUTE = 'aether-sso.login';

    /**
     * @param  string  $providerLabel  The identity provider's name, as the button names it.
     * @param  ?string  $label  The button's whole label, or null to name the provider.
     * @param  ButtonIcon  $icon  The icon beside the label.
     * @param  ?string  $iconUrl  The image a custom icon shows.
     * @param  ButtonStyle  $style  The button's colors.
     * @param  ReturnPathValidator  $validator  Decides which return paths the link may carry.
     */
    public function __construct(
        private string $providerLabel,
        private ?string $label,
        private ButtonIcon $icon,
        private ?string $iconUrl,
        private ButtonStyle $style,
        private ReturnPathValidator $validator,
    ) {}

    /**
     * Build the button from the add-on's settings.
     *
     * @param  array<string, mixed>  $config  The add-on's settings, as `config('aether-sso')` returns them.
     * @return self The button those settings describe.
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            self::text($config['provider_label'] ?? null) ?? 'UAMS',
            self::text($config['button_label'] ?? null),
            ButtonIcon::fromSetting($config['button_icon'] ?? null),
            self::text($config['button_icon_url'] ?? null),
            ButtonStyle::fromSetting($config['button_style'] ?? null),
            ReturnPathValidator::fromConfig($config),
        );
    }

    /**
     * Build the button from the application's `aether-sso` settings.
     *
     * @return self The button the settings describe.
     */
    public static function configured(): self
    {
        return self::fromConfig([
            'provider_label' => config('aether-sso.provider_label'),
            'button_label' => config('aether-sso.button_label'),
            'button_icon' => config('aether-sso.button_icon'),
            'button_icon_url' => config('aether-sso.button_icon_url'),
            'button_style' => config('aether-sso.button_style'),
            'allowed_hosts' => config('aether-sso.allowed_hosts'),
        ]);
    }

    /**
     * The identity provider's name, as the Control Panel login page shows it.
     *
     * @return string The provider's name.
     */
    public function providerLabel(): string
    {
        return $this->providerLabel;
    }

    /**
     * The button's label.
     *
     * @param  mixed  $override  A label the template passed, which wins when it holds text.
     * @return string The label to show.
     */
    public function label(mixed $override = null): string
    {
        return self::text($override) ?? $this->label ?? 'Sign in with '.$this->providerLabel;
    }

    /**
     * The link that starts a sign-in.
     *
     * A return path the validator would replace is left off, so the link never
     * carries a destination this site will not send anyone to.
     *
     * @param  mixed  $redirect  Where the person asked to go once signed in, or null for nowhere in particular.
     * @return string The URL of the sign-in route.
     */
    public function url(mixed $redirect = null): string
    {
        $path = self::text($redirect);
        $keep = $path !== null && $this->validator->validate($path) === $path;

        return route(self::ROUTE, $keep ? ['redirect' => $path] : []);
    }

    /**
     * The icon's markup, when the icon is Microsoft's logo.
     *
     * @return ?string The SVG, or null for no logo.
     */
    public function iconSvg(): ?string
    {
        return $this->icon === ButtonIcon::Microsoft ? ButtonIcon::MICROSOFT_SVG : null;
    }

    /**
     * The image a custom icon shows, when it is a path on this site or a web URL.
     *
     * @return ?string The image URL, or null for no image.
     */
    public function iconUrl(): ?string
    {
        if ($this->icon !== ButtonIcon::Custom || $this->iconUrl === null) {
            return null;
        }

        // Take a path on this site, but not a protocol-relative URL
        if (str_starts_with($this->iconUrl, '/')) {
            return str_starts_with($this->iconUrl, '//') ? null : $this->iconUrl;
        }

        // Otherwise take only a web URL naming a host
        $parts = parse_url($this->iconUrl);

        return isset($parts['scheme'], $parts['host']) && in_array(mb_strtolower($parts['scheme']), ['https', 'http'], true) ? $this->iconUrl : null;
    }

    /**
     * The button's colors.
     *
     * @return ButtonStyle The style to draw.
     */
    public function style(): ButtonStyle
    {
        return $this->style;
    }

    /**
     * A value as trimmed text, or null when it holds none.
     *
     * @param  mixed  $value  The value to read.
     * @return ?string The trimmed text, or null.
     */
    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
