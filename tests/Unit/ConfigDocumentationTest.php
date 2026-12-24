<?php

declare(strict_types=1);

/**
 * Every setting in `config/aether-sso.php` reads its own environment variable
 * and has a row in the README's configuration table naming both.
 *
 * Which setting a variable drives is found by evaluating the config file with
 * that one variable set and reading which setting changed, not by parsing it.
 *
 * @command  vendor/bin/pest tests/Unit/ConfigDocumentationTest.php
 */

/**
 * Evaluate the config file, with the given variable set while it is read.
 *
 * @param  string|null  $name  The variable to set to `true`, or null for none.
 * @return array<string, mixed> The settings by dotted key, lists kept whole.
 */
function ssoConfigDocsSettings(?string $name = null): array
{
    // Set the variable where Laravel's env() reads it
    if ($name !== null) {
        $_SERVER[$name] = $_ENV[$name] = 'true';
    }

    try {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2).'/config/aether-sso.php';
    } finally {
        // Leave the process environment as it was found
        if ($name !== null) {
            unset($_SERVER[$name], $_ENV[$name]);
        }
    }

    // Flatten keyed groups to dotted keys, keeping each list as one setting
    $flat = [];
    foreach ($config as $key => $value) {
        if (is_array($value) && ! array_is_list($value)) {
            foreach ($value as $inner => $leaf) {
                $flat[$key.'.'.$inner] = $leaf;
            }
        } else {
            $flat[$key] = $value;
        }
    }

    return $flat;
}

/**
 * Each environment variable the config file names, paired with the setting it
 * changes when set.
 *
 * @return array<string, list<string>> The settings each variable changes, keyed by variable.
 */
function ssoConfigDocsVariables(): array
{
    // Find every variable name the file reads
    preg_match_all("/env\\('(AETHER_SSO_\\w+)'/", (string) file_get_contents(dirname(__DIR__, 2).'/config/aether-sso.php'), $matches);

    $defaults = ssoConfigDocsSettings();
    $changed = [];

    // Set each variable alone and record which settings move
    foreach ($matches[1] as $name) {
        $changed[$name] = array_keys(array_filter(
            ssoConfigDocsSettings($name),
            static fn (mixed $value, string $key): bool => $value !== $defaults[$key],
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    return $changed;
}

it('pairs every setting with exactly one environment variable of its own', function (): void {
    // Read the settings each variable changes
    $variables = ssoConfigDocsVariables();

    // Expect each variable to change one setting, and every setting to be changed by one
    expect(array_map(count(...), $variables))->each->toBe(1)
        ->and(array_merge(...array_values($variables)))->toEqualCanonicalizing(array_keys(ssoConfigDocsSettings()));
});

it('names each setting and its variable in a README table row', function (string $name, string $key): void {
    // Read the README
    $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');

    // Expect a row that opens with the setting and its variable
    expect($readme)->toContain('| `'.$key.'` | `'.$name.'` |');
})->with(fn (): array => array_map(
    static fn (string $name, array $keys): array => [$name, $keys[0] ?? ''],
    array_keys(ssoConfigDocsVariables()),
    array_values(ssoConfigDocsVariables()),
));
