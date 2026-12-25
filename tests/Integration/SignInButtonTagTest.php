<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\Button\ButtonIcon;
use UAMSWeb\Aether\Sso\Button\ButtonStyle;
use UAMSWeb\Aether\Sso\Button\SignInButton;

/**
 * The `{{ sso:login_button }}` tag, rendered through Antlers without a
 * browser, and the button settings it reads.
 *
 * @command  vendor/bin/pest tests/Integration/SignInButtonTagTest.php
 */
beforeEach(function (): void {
    ssoEnableSignIn();
});

/**
 * The relative luminance of a six-digit hex color, as WCAG 2 defines it.
 *
 * @param  string  $hex  The color, such as `#5E5E5E`.
 * @return float The luminance, from 0 for black to 1 for white.
 */
function signInButtonLuminance(string $hex): float
{
    // Read each channel and linearize it
    $channels = array_map(static function (string $pair): float {
        $value = hexdec($pair) / 255;

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }, str_split(ltrim($hex, '#'), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

/**
 * The WCAG 2 contrast ratio of two colors.
 *
 * @param  string  $first  One color.
 * @param  string  $second  The other color.
 * @return float The ratio, from 1 to 21.
 */
function signInButtonContrast(string $first, string $second): float
{
    $lighter = max(signInButtonLuminance($first), signInButtonLuminance($second));
    $darker = min(signInButtonLuminance($first), signInButtonLuminance($second));

    return ($lighter + 0.05) / ($darker + 0.05);
}

it('renders an anchor with the configured label and a login URL carrying the return path', function (): void {
    // Render the button with a return path on this site
    $html = ssoRenderTemplate('{{ sso:login_button redirect="/account?tab=1" }}');

    // Expect a link to the sign-in route carrying the path, with the default label
    expect($html)
        ->toContain('<a href="http://localhost/sso/login?redirect=%2Faccount%3Ftab%3D1" class="aether-sso-button aether-sso-button--light">')
        ->toContain('<span>Sign in with Test Provider</span></a>');
});

it('leads to the sign-in route with no return path when none is asked for', function (): void {
    expect(ssoRenderTemplate('{{ sso:login_button }}'))->toContain('<a href="http://localhost/sso/login" class=');
});

it('drops a return path the validator would refuse', function (string $redirect): void {
    // Render the button with a return path off this site
    $html = ssoRenderTemplate('{{ sso:login_button redirect="'.$redirect.'" }}');

    // Expect the link to carry no return path at all
    expect($html)->toContain('<a href="http://localhost/sso/login" class=')
        ->and($html)->not->toContain('redirect=');
})->with([
    'another host' => ['https://elsewhere.example/account'],
    'a protocol-relative URL' => ['//elsewhere.example/account'],
    'a script URL' => ['javascript:alert(1)'],
    'a backslash path' => ['/\\elsewhere.example'],
]);

it('keeps a return URL on an allowed host', function (): void {
    // Allow one other host
    config(['aether-sso.allowed_hosts' => ['portal.example']]);

    // Expect the URL to be carried
    expect(ssoRenderTemplate('{{ sso:login_button redirect="https://portal.example/home" }}'))
        ->toContain('href="http://localhost/sso/login?redirect=https%3A%2F%2Fportal.example%2Fhome"');
});

it('takes the configured label, then the template label over it, and adds classes', function (): void {
    // Configure a whole label
    config(['aether-sso.button_label' => 'Staff sign-in']);

    // Expect the configured label, then the template's in its place, and the template's classes
    expect(ssoRenderTemplate('{{ sso:login_button }}'))->toContain('<span>Staff sign-in</span>')
        ->and(ssoRenderTemplate('{{ sso:login_button label=" Editors " class=" wide primary " }}'))
        ->toContain('<span>Editors</span>')
        ->toContain('class="aether-sso-button aether-sso-button--light wide primary"');
});

it('escapes the label and the classes', function (): void {
    // Configure a label carrying markup
    config(['aether-sso.button_label' => '<b>Sign in</b>']);

    // Expect it shown as text
    expect(ssoRenderTemplate('{{ sso:login_button class=\'x" onclick="y\' }}'))
        ->toContain('<span>&lt;b&gt;Sign in&lt;/b&gt;</span>')
        ->toContain('class="aether-sso-button aether-sso-button--light x&quot; onclick=&quot;y"');
});

it('renders nothing while single sign-on is off', function (): void {
    // Turn single sign-on off
    config(['aether-sso.enabled' => false]);

    expect(ssoRenderTemplate('[{{ sso:login_button }}]'))->toBe('[]');
});

it('draws the configured icon', function (string $icon, ?string $url, string $expected, string $absent): void {
    // Configure the icon
    config(['aether-sso.button_icon' => $icon, 'aether-sso.button_icon_url' => $url]);

    // Expect the icon drawn as configured, and no other
    $html = ssoRenderTemplate('{{ sso:login_button }}');
    expect($html)->toContain($expected)
        ->and($html)->not->toContain($absent);
})->with([
    'Microsoft' => ['microsoft', null, '<span class="aether-sso-button__icon" aria-hidden="true">'.ButtonIcon::MICROSOFT_SVG.'</span>', '<img'],
    'an unknown icon, as Microsoft' => ['other', null, ButtonIcon::MICROSOFT_SVG, '<img'],
    'none' => ['none', null, '<a href="http://localhost/sso/login" class="aether-sso-button aether-sso-button--light"><span>Sign in', 'aether-sso-button__icon"'],
    'Microsoft, ignoring an image URL' => ['microsoft', '/images/idp.svg', ButtonIcon::MICROSOFT_SVG, '<img'],
    'a custom path' => ['custom', '/images/idp.svg', '<img class="aether-sso-button__icon" src="/images/idp.svg" alt="">', '<svg'],
    'a custom web URL' => ['Custom ', 'https://cdn.example/idp.png', 'src="https://cdn.example/idp.png"', '<svg'],
    'a custom plain-HTTP URL' => ['custom', 'http://cdn.example/idp.png', 'src="http://cdn.example/idp.png"', '<svg'],
    'a custom web URL with an upper-case scheme' => ['custom', 'HTTPS://cdn.example/idp.png', 'src="HTTPS://cdn.example/idp.png"', '<svg'],
    'a custom URL with no host, dropped' => ['custom', 'https:idp.png', '"><span>Sign in', '<img'],
    'a custom script URL, dropped' => ['custom', 'javascript:alert(1)', '"><span>Sign in', '<img'],
    'a custom protocol-relative URL, dropped' => ['custom', '//cdn.example/idp.png', '"><span>Sign in', '<img'],
    'a custom icon with no URL' => ['custom', null, '"><span>Sign in', '<img'],
]);

it('draws the configured style, and light for an unknown one', function (string $setting, string $class): void {
    // Configure the style
    config(['aether-sso.button_style' => $setting]);

    expect(ssoRenderTemplate('{{ sso:login_button }}'))->toContain('class="aether-sso-button '.$class.'"');
})->with([
    'light' => ['light', 'aether-sso-button--light'],
    'dark' => [' Dark', 'aether-sso-button--dark'],
    'unknown' => ['blue', 'aether-sso-button--light'],
]);

it('styles both colors once per request, with a visible focus outline', function (): void {
    // Render two buttons on one page
    $html = ssoRenderTemplate('{{ sso:login_button }}{{ sso:login_button }}');

    // Expect one style block, carrying each style's colors and the focus outline
    expect(substr_count($html, '<style>'))->toBe(1)
        ->and(explode('<a href=', $html, 2)[0])->toContain('<style>')
        ->and(substr_count($html, '<a href='))->toBe(2)
        ->and($html)->toContain('.aether-sso-button:focus-visible { outline: 2px solid #FFFFFF; outline-offset: 2px; box-shadow: 0 0 0 2px #000000; }');
    foreach (ButtonStyle::cases() as $style) {
        expect($html)->toContain(".aether-sso-button--{$style->value} { background-color: {$style->background()}; color: {$style->text()}; border-color: {$style->border()}; }");
    }
});

it('gives each style text contrast of at least 4.5:1', function (ButtonStyle $style): void {
    expect(signInButtonContrast($style->text(), $style->background()))->toBeGreaterThanOrEqual(4.5);
})->with(ButtonStyle::cases());

it('measures contrast as WCAG does', function (): void {
    // Control: black on white is 21:1 and a color on itself is 1:1, so the measure can tell a failing pair from a passing one
    expect(round(signInButtonContrast('#000000', '#FFFFFF'), 2))->toBe(21.0)
        ->and(signInButtonContrast('#777777', '#777777'))->toBe(1.0)
        ->and(signInButtonContrast('#777777', '#FFFFFF'))->toBeLessThan(4.5);
});

it('reads its settings with defaults for missing, empty and unknown values', function (): void {
    // Build the button from settings that hold nothing usable
    $button = SignInButton::fromConfig(['provider_label' => '  ', 'button_icon' => null, 'button_style' => 7]);

    // Expect the provider's default name, Microsoft's logo and the light style
    expect($button->providerLabel())->toBe('UAMS')
        ->and($button->label())->toBe('Sign in with UAMS')
        ->and($button->label('  '))->toBe('Sign in with UAMS')
        ->and($button->iconSvg())->toBe(ButtonIcon::MICROSOFT_SVG)
        ->and($button->iconUrl())->toBeNull()
        ->and($button->style())->toBe(ButtonStyle::Light)
        ->and($button->url())->toBe('http://localhost/sso/login');
});

it('trims the configured names', function (): void {
    $button = SignInButton::fromConfig(['provider_label' => ' Provider ', 'button_label' => ' Staff sign-in ']);

    expect($button->providerLabel())->toBe('Provider')
        ->and($button->label())->toBe('Staff sign-in');
});
