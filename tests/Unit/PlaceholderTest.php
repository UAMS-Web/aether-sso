<?php

declare(strict_types=1);

/**
 * The template's placeholder names are gone from the add-on's own files.
 *
 * The add-on was generated from the organization's Statamic add-on template, whose name,
 * namespace and display name it replaced (`UAMS-Web/aether-sso#1`). A placeholder
 * left behind names the wrong package to Composer, Statamic or a reader, so this
 * test fails on the first one that comes back. `docs/DECISIONS.md` and the guard
 * tests in `scripts/` cite template tickets by qualified reference and are not
 * scanned; the synced files are never edited here and are not scanned either.
 *
 * @command  vendor/bin/pest tests/Unit/PlaceholderTest.php
 */

/**
 * The pattern the README's placeholder search uses, built so this file does not match it.
 *
 * @return string A case-insensitive PCRE pattern.
 */
function placeholderPattern(): string
{
    return '/addon[-_ ]?'.'template/i';
}

/**
 * Every file the placeholder search covers, relative to the repository root.
 *
 * @return list<string> The paths to scan.
 */
function placeholderScannedFiles(): array
{
    // Name the root files, then collect each scanned directory's files
    $root = dirname(__DIR__, 2);
    $files = ['composer.json', 'package.json', 'README.md', 'AGENTS.md', 'CONTRIBUTING.md', 'docs/DEVELOPMENT.md', 'docs/SUBMISSION.md'];

    foreach (['src', 'tests', 'config', 'docs/wiki'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
        }
    }

    return $files;
}

it('finds the placeholder in a line that carries it', function (): void {
    // Expect the pattern to match each placeholder form, so an empty scan below means something
    expect(preg_match(placeholderPattern(), 'uams-web/statamic-addon-'.'template'))->toBe(1)
        ->and(preg_match(placeholderPattern(), 'UAMSWeb\\Addon'.'Template'))->toBe(1)
        ->and(preg_match(placeholderPattern(), 'Statamic Addon '.'Template'))->toBe(1)
        ->and(preg_match(placeholderPattern(), 'uams-web/aether-sso'))->toBe(0);
});

it("scans a non-empty set of the add-on's files", function (): void {
    // Expect the scan to cover the service provider and composer.json, so it is not reading nothing
    expect(placeholderScannedFiles())->toContain('src/ServiceProvider.php')
        ->and(placeholderScannedFiles())->toContain('composer.json');
});

it("leaves no template placeholder in the add-on's own files", function (): void {
    // Collect each line that still carries a placeholder
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach (placeholderScannedFiles() as $path) {
        foreach (file($root.'/'.$path) ?: [] as $number => $line) {
            if (preg_match(placeholderPattern(), $line) === 1) {
                $hits[] = $path.':'.($number + 1);
            }
        }

        // Expect the file name itself to be renamed too
        if (preg_match(placeholderPattern(), $path) === 1) {
            $hits[] = $path;
        }
    }

    // Expect none
    expect($hits)->toBe([]);
});
