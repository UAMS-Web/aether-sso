<?php

declare(strict_types=1);

use UAMSWeb\Aether\Sso\SignIn\ReturnPathValidator;

/**
 * Where a person may be sent once signed in: a path on this site, or an
 * absolute URL on an allowed host, and the home page for anything else.
 *
 * @command  vendor/bin/pest tests/Unit/ReturnPathValidatorTest.php
 */

/**
 * A validator allowing the one fixture host.
 *
 * @return ReturnPathValidator The validator under test.
 */
function ssoReturnPathValidator(): ReturnPathValidator
{
    return ReturnPathValidator::fromConfig(['allowed_hosts' => ['apps.example.test']]);
}

it('keeps a path on this site', function (string $path): void {
    // Expect the path back unchanged
    expect(ssoReturnPathValidator()->validate($path))->toBe($path);
})->with([
    'root' => '/',
    'page' => '/cp/collections',
    'query and fragment' => '/news?page=2#top',
]);

it('sends an open-redirect attempt to the home page', function (string $target): void {
    // Expect the home page instead of the target
    expect(ssoReturnPathValidator()->validate($target))->toBe('/');
})->with([
    'absolute external URL' => 'https://evil.example.net/phish',
    'protocol-relative URL' => '//evil.example.net/phish',
    'slash then backslash' => '/\\evil.example.net/phish',
    'javascript URL' => 'javascript:alert(1)',
    'javascript URL in capitals' => 'JavaScript:alert(1)',
    'backslash then slash' => '\\/evil.example.net',
    'tab inside a protocol-relative URL' => "/\t/evil.example.net",
    'newline inside a protocol-relative URL' => "/\n/evil.example.net",
    'data URL' => 'data:text/html,<script>alert(1)</script>',
    'relative path without a slash' => 'evil.example.net',
    'scheme with no host' => 'https:evil.example.net',
    'credentials before an allowed host' => 'https://apps.example.test@evil.example.net/',
    'credentials naming an allowed host' => 'https://user:pass@apps.example.test/',
    'user name before an allowed host' => 'https://user@apps.example.test/',
    'password alone before an allowed host' => 'https://:pass@apps.example.test/',
    'non-web scheme on an allowed host' => 'ftp://apps.example.test/',
    'unparsable URL' => 'http:///apps.example.test',
    'invalid UTF-8' => "/\xC3\x28",
]);

it('sends a missing or empty return path to the home page', function (mixed $target): void {
    // Expect the home page for anything that is not a usable string
    expect(ssoReturnPathValidator()->validate($target))->toBe('/');
})->with([
    'null' => null,
    'empty string' => '',
    'array' => [['/cp']],
]);

it('honors an absolute URL on an allowed host', function (string $target): void {
    // Expect the URL back unchanged
    expect(ssoReturnPathValidator()->validate($target))->toBe($target);
})->with([
    'https' => 'https://apps.example.test/dashboard',
    'http' => 'http://apps.example.test/',
    'host in capitals' => 'https://APPS.Example.TEST/dashboard',
    'scheme in capitals' => 'HTTPS://apps.example.test/dashboard',
    'with a port' => 'https://apps.example.test:8443/dashboard',
]);

it('refuses a host that only looks like an allowed one', function (string $target): void {
    // Expect the home page for each lookalike
    expect(ssoReturnPathValidator()->validate($target))->toBe('/');
})->with([
    'allowed host as a subdomain' => 'https://apps.example.test.evil.example.net/',
    'allowed host as a suffix' => 'https://evilapps.example.test/',
    'subdomain of an allowed host' => 'https://x.apps.example.test/',
    'trailing dot' => 'https://apps.example.test./',
    'allowed host in the path' => 'https://evil.example.net/apps.example.test',
]);

it('refuses every absolute URL when no host is allowed', function (): void {
    // Build a validator with the default empty list
    $validator = ReturnPathValidator::fromConfig(['allowed_hosts' => []]);

    // Expect an absolute URL to fall back and a path to stay
    expect($validator->validate('https://apps.example.test/'))->toBe('/')
        ->and($validator->validate('/cp'))->toBe('/cp');
});

it('reads the allowed hosts trimmed and lower-cased, skipping non-strings', function (): void {
    // Build a validator from an untidy setting
    $validator = ReturnPathValidator::fromConfig(['allowed_hosts' => [' Apps.Example.TEST ', '', '  ', 42]]);

    // Expect the tidied host to be honored, and an empty entry to let no URL without a host through
    expect($validator->validate('https://apps.example.test/'))->toBe('https://apps.example.test/')
        ->and($validator->validate('https:evil.example.net'))->toBe('/')
        ->and($validator->validate(''))->toBe('/');
});

it('allows no host when the setting is missing or not a list', function (mixed $setting): void {
    // Build a validator from a setting that names no host
    $validator = ReturnPathValidator::fromConfig(['allowed_hosts' => $setting]);

    // Expect an absolute URL to fall back
    expect($validator->validate('https://apps.example.test/'))->toBe('/');
})->with([
    'missing' => null,
    'a string' => 'apps.example.test',
]);
