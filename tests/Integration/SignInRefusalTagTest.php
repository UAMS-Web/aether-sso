<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\SignIn\RefusalNotice;
use UAMSWeb\Aether\Sso\SignIn\SignInRefused;

/**
 * The `{{ sso:error }}` tag, which tells a person why their sign-in was refused.
 *
 * @command  vendor/bin/pest tests/Integration/SignInRefusalTagTest.php
 */
it('shows why the last sign-in was refused', function (string $reason, string $message): void {
    // Flash a refusal, as the response route does
    session()->flash(RefusalNotice::SESSION_KEY, $reason);

    expect(ssoRenderTemplate('{{ sso:error }}'))->toContain('<div class="aether-sso-error" role="alert">')->toContain("<p>{$message}</p>");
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

    expect(ssoRenderTemplate('[{{ sso:error }}]'))->toBe('[]');
})->with([
    'nothing flashed' => [null],
    'an empty reason' => [''],
    'a non-text reason' => [[SignInRefused::DEACTIVATED]],
]);
