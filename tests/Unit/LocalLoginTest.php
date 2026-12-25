<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\SignIn\LocalLogin;

/**
 * Reading the `local_login` setting.
 *
 * @command  vendor/bin/pest tests/Unit/LocalLoginTest.php
 */
// The dataset holds plain values, so the file still loads where `LocalLogin` does not exist
it('reads the setting, and restricts sign-in to super users for anything it does not know', function (mixed $value, string $expected): void {
    expect(LocalLogin::fromSetting($value)->value)->toBe($expected);
})->with([
    'everyone' => ['everyone', 'everyone'],
    'super' => ['super', 'super'],
    'nobody, padded and in capitals' => [' Nobody ', 'nobody'],
    'a mistyped value' => ['none', 'super'],
    'nothing' => [null, 'super'],
    'not text' => [true, 'super'],
]);
