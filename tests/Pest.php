<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Sso\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

/**
 * Turn single sign-on on, and register the add-on's routes as its boot does
 * when it is on, without booting the application again.
 *
 * The add-on registers its routes only when `enabled` is on at boot, and a test
 * boots with it off; `ControlPanelSignInTest` boots once with it on to show the
 * boot does the same.
 */
function ssoEnableSignIn(): void
{
    // Turn single sign-on on, and name the provider so assertions can find it
    config(['aether-sso.enabled' => true, 'aether-sso.provider_label' => 'Test Provider']);

    // Load the routes file into the web group, as Statamic loads an add-on's
    Route::middleware('web')->group(__DIR__.'/../routes/web.php');
    Route::getRoutes()->refreshNameLookups();
}

/**
 * Render a template through Antlers, as a site's own template, which may call
 * tags; Antlers refuses tags in untrusted content such as an entry's fields.
 *
 * @param  string  $template  The template.
 * @return string The rendered HTML.
 */
function ssoRenderTemplate(string $template): string
{
    return (string) Antlers::parse($template, [], true);
}
