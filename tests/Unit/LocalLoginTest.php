<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\SignIn\LocalLogin;

/**
 * Reading the `local_login` setting.
 *
 * @command  vendor/bin/pest tests/Unit/LocalLoginTest.php
 */
it('reads the setting, and restricts sign-in to super users for anything it does not know', function (mixed $value, LocalLogin $expected): void {
    expect(LocalLogin::fromSetting($value))->toBe($expected);
})->with([
    'everyone' => ['everyone', LocalLogin::Everyone],
    'super' => ['super', LocalLogin::Super],
    'nobody, padded and in capitals' => [' Nobody ', LocalLogin::Nobody],
    'a mistyped value' => ['none', LocalLogin::Super],
    'nothing' => [null, LocalLogin::Super],
    'not text' => [true, LocalLogin::Super],
]);
