<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Sso\Button\ButtonIcon;
use UAMSWeb\Aether\Sso\Button\ButtonStyle;
use UAMSWeb\Aether\Sso\Button\SignInButton;
use UAMSWeb\Aether\Sso\SignIn\RefusalNotice;
use UAMSWeb\Aether\Sso\SignIn\SignInRefused;

/**
 * The sign-in button: the `{{ sso:login_button }}` and `{{ sso:error }}` tags,
 * rendered through Antlers without a browser, the sign-in route they lead to,
 * and the button on the Control Panel login page.
 *
 * @command  vendor/bin/pest tests/Integration/SignInButtonTest.php
 */
beforeEach(function (): void {
    // Boot again with single sign-on on, since the add-on registers its route only then
    $_SERVER['AETHER_SSO_ENABLED'] = $_ENV['AETHER_SSO_ENABLED'] = 'true';
    try {
        $this->refreshApplication();
    } finally {
        unset($_SERVER['AETHER_SSO_ENABLED'], $_ENV['AETHER_SSO_ENABLED']);
    }

    // Leave the Control Panel's built assets out, as Statamic's test case does on its own boot
    $this->withoutVite();

    // Name the provider so the assertions can find it
    config(['aether-sso.provider_label' => 'Test Provider']);
});

/**
 * Render a template through Antlers, as a site's own template, which may call
 * tags; Antlers refuses tags in untrusted content such as an entry's fields.
 *
 * @param  string  $template  The template.
 * @return string The rendered HTML.
 */
function signInButtonRender(string $template): string
{
    return (string) Antlers::parse($template, [], true);
}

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
    $html = signInButtonRender('{{ sso:login_button redirect="/account?tab=1" }}');

    // Expect a link to the sign-in route carrying the path, with the default label
    expect($html)
        ->toContain('<a href="http://localhost/sso/login?redirect=%2Faccount%3Ftab%3D1" class="aether-sso-button aether-sso-button--light">')
        ->toContain('<span>Sign in with Test Provider</span></a>');
});

it('leads to the sign-in route with no return path when none is asked for', function (): void {
    expect(signInButtonRender('{{ sso:login_button }}'))->toContain('<a href="http://localhost/sso/login" class=');
});

it('drops a return path the validator would refuse', function (string $redirect): void {
    // Render the button with a return path off this site
    $html = signInButtonRender('{{ sso:login_button redirect="'.$redirect.'" }}');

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
    expect(signInButtonRender('{{ sso:login_button redirect="https://portal.example/home" }}'))
        ->toContain('href="http://localhost/sso/login?redirect=https%3A%2F%2Fportal.example%2Fhome"');
});

it('takes the configured label, then the template label over it, and adds classes', function (): void {
    // Configure a whole label
    config(['aether-sso.button_label' => 'Staff sign-in']);

    // Expect the configured label, then the template's in its place, and the template's classes
    expect(signInButtonRender('{{ sso:login_button }}'))->toContain('<span>Staff sign-in</span>')
        ->and(signInButtonRender('{{ sso:login_button label=" Editors " class=" wide primary " }}'))
        ->toContain('<span>Editors</span>')
        ->toContain('class="aether-sso-button aether-sso-button--light wide primary"');
});

it('escapes the label and the classes', function (): void {
    // Configure a label carrying markup
    config(['aether-sso.button_label' => '<b>Sign in</b>']);

    // Expect it shown as text
    expect(signInButtonRender('{{ sso:login_button class=\'x" onclick="y\' }}'))
        ->toContain('<span>&lt;b&gt;Sign in&lt;/b&gt;</span>')
        ->toContain('class="aether-sso-button aether-sso-button--light x&quot; onclick=&quot;y"');
});

it('renders nothing while single sign-on is off', function (): void {
    // Turn single sign-on off
    config(['aether-sso.enabled' => false]);

    expect(signInButtonRender('[{{ sso:login_button }}]'))->toBe('[]');
});

it('draws the configured icon', function (string $icon, ?string $url, string $expected, string $absent): void {
    // Configure the icon
    config(['aether-sso.button_icon' => $icon, 'aether-sso.button_icon_url' => $url]);

    // Expect the icon drawn as configured, and no other
    $html = signInButtonRender('{{ sso:login_button }}');
    expect($html)->toContain($expected)
        ->and($html)->not->toContain($absent);
})->with([
    'Microsoft' => ['microsoft', null, '<span class="aether-sso-button__icon" aria-hidden="true">'.ButtonIcon::MICROSOFT_SVG.'</span>', '<img'],
    'an unknown icon, as Microsoft' => ['other', null, ButtonIcon::MICROSOFT_SVG, '<img'],
    'none' => ['none', null, '<a href="http://localhost/sso/login" class="aether-sso-button aether-sso-button--light"><span>Sign in', 'aether-sso-button__icon"'],
    'Microsoft, ignoring an image URL' => ['microsoft', '/images/idp.svg', ButtonIcon::MICROSOFT_SVG, '<img'],
    'a custom path' => ['custom', '/images/idp.svg', '<img class="aether-sso-button__icon" src="/images/idp.svg" alt="">', '<svg'],
    'a custom web URL' => ['Custom ', 'https://cdn.example/idp.png', 'src="https://cdn.example/idp.png"', '<svg'],
    'a custom web URL with an upper-case scheme' => ['custom', 'HTTPS://cdn.example/idp.png', 'src="HTTPS://cdn.example/idp.png"', '<svg'],
    'a custom URL with no host, dropped' => ['custom', 'https:idp.png', '"><span>Sign in', '<img'],
    'a custom script URL, dropped' => ['custom', 'javascript:alert(1)', '"><span>Sign in', '<img'],
    'a custom protocol-relative URL, dropped' => ['custom', '//cdn.example/idp.png', '"><span>Sign in', '<img'],
    'a custom icon with no URL' => ['custom', null, '"><span>Sign in', '<img'],
]);

it('draws the configured style, and light for an unknown one', function (string $setting, string $class): void {
    // Configure the style
    config(['aether-sso.button_style' => $setting]);

    expect(signInButtonRender('{{ sso:login_button }}'))->toContain('class="aether-sso-button '.$class.'"');
})->with([
    'light' => ['light', 'aether-sso-button--light'],
    'dark' => [' Dark', 'aether-sso-button--dark'],
    'unknown' => ['blue', 'aether-sso-button--light'],
]);

it('styles both colors once per request, with a visible focus outline', function (): void {
    // Render two buttons on one page
    $html = signInButtonRender('{{ sso:login_button }}{{ sso:login_button }}');

    // Expect one style block, carrying each style's colors and the focus outline
    expect(substr_count($html, '<style>'))->toBe(1)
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

it('shows why the last sign-in was refused', function (string $reason, string $message): void {
    // Flash a refusal, as the response route does
    session()->flash(RefusalNotice::SESSION_KEY, $reason);

    expect(signInButtonRender('{{ sso:error }}'))->toContain('<div class="aether-sso-error" role="alert">')->toContain("<p>{$message}</p>");
})->with([
    'registration closed' => [SignInRefused::REGISTRATION_CLOSED, 'This site has no account for you yet. Ask the site&#039;s administrator to add you.'],
    'missing email' => [SignInRefused::MISSING_EMAIL, 'Your account did not share an email address, so this site could not set up an account for you. Contact the IT help desk.'],
    'deactivated' => [SignInRefused::DEACTIVATED, 'Your account on this site is deactivated. Ask the site&#039;s administrator to restore it.'],
    'denied by policy' => [SignInRefused::DENIED_BY_POLICY, 'This site does not allow you to sign in. Ask the site&#039;s administrator if you need access.'],
    'an unknown reason' => ['something_else', 'Sign-in did not finish. Try again, or ask the site&#039;s administrator for help.'],
]);

it('shows nothing when no sign-in was refused', function (mixed $reason): void {
    // Flash nothing, or an empty or non-text reason
    if ($reason !== null) {
        session()->flash(RefusalNotice::SESSION_KEY, $reason);
    }

    expect(signInButtonRender('[{{ sso:error }}]'))->toBe('[]');
})->with([
    'nothing flashed' => [null],
    'an empty reason' => [''],
    'a non-text reason' => [[SignInRefused::DEACTIVATED]],
]);

it('registers the sign-in route when single sign-on is on', function (): void {
    expect(config('aether-sso.enabled'))->toBeTrue()
        ->and(route('aether-sso.login'))->toBe('http://localhost/sso/login');
});

it('answers the sign-in route with 503 while single sign-on is on, and 404 once it is turned off', function (): void {
    // Expect the route to say sign-in cannot start yet
    $this->get('/sso/login')->assertStatus(503);

    // Turn single sign-on off after the route was registered, and expect the route to refuse
    config(['aether-sso.enabled' => false]);
    $this->get('/sso/login')->assertNotFound();
});

it('shows the sign-in button on the Control Panel login page, returning to the Control Panel', function (): void {
    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('auth/Login')
        ->where('oauthEnabled', true)
        ->where('emailLoginEnabled', true)
        ->has('providers', 1)
        ->where('providers.0', [
            'name' => 'aether-sso',
            'label' => 'Test Provider',
            'icon' => ButtonIcon::MICROSOFT_SVG,
            'url' => 'http://localhost/sso/login?redirect=%2Fcp',
        ]));
});

it('shows the Control Panel button as a label alone without the Microsoft icon', function (): void {
    // Configure a custom icon, which the login page cannot draw
    config(['aether-sso.button_icon' => 'custom', 'aether-sso.button_icon_url' => '/idp.svg']);

    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('providers.0.icon', null));
});

it('leaves the Control Panel login page as Statamic draws it while single sign-on is off', function (): void {
    // Turn single sign-on off
    config(['aether-sso.enabled' => false]);

    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('oauthEnabled', false)
        ->where('emailLoginEnabled', true)
        ->where('providers', []));
});

it("keeps Statamic's own OAuth providers ahead of the sign-in button", function (): void {
    // Turn on one Statamic OAuth provider, with the route its button leads to, as Statamic registers it at boot
    config(['statamic.oauth.enabled' => true, 'statamic.oauth.providers' => ['github' => 'GitHub'], 'statamic.oauth.email_login_enabled' => false]);
    Route::get('oauth/{provider}', fn (): string => '')->name('statamic.oauth.login');
    Route::getRoutes()->refreshNameLookups();

    // Expect Statamic's provider first, as Statamic built it, then the sign-in button
    $this->get(route('statamic.cp.login'))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('oauthEnabled', true)
        ->where('emailLoginEnabled', false)
        ->has('providers', 2)
        ->where('providers.0.name', 'github')
        ->where('providers.0.label', 'GitHub')
        ->where('providers.0.url', 'http://localhost/oauth/github?redirect=/cp')
        ->where('providers.1.name', 'aether-sso'));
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
