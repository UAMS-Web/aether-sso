<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use UAMSWeb\Aether\Sso\Identity\UserMatcher;
use UAMSWeb\Aether\Sso\Tests\Fixtures\ArchViolation;

/**
 * The add-on's code ships no debugging or process-ending call.
 *
 * `arch()` is static and reads direct references only: a class name built in a
 * string or reached by dynamic dispatch is not seen, and a passing rule says
 * nothing about behavior. A rule to keep `src/` out of the host site's `App\`
 * namespace is not here: the matcher did not report a reference to a class in
 * that namespace in this package, so such a rule could not fail.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on ships no debugging or process-ending call')
    ->expect('UAMSWeb\Aether\Sso')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'ray', 'die', 'exit', 'eval'])
    ->ignoring('UAMSWeb\Aether\Sso\Tests');

// Control for the call rule: the matcher sees a debugging call where one is made
arch('the call check sees a debugging call where one is made')
    ->expect(ArchViolation::class)
    ->toUse('var_dump');

arch("the matcher reaches users only through Statamic's user repository")
    ->expect(UserMatcher::class)
    ->not->toUse(['Statamic\Stache', Stache::class, 'Statamic\Auth\File', 'Statamic\Auth\Eloquent', 'Illuminate\Database', DB::class]);

// Control for the repository rule: the matcher sees the repository facade the matcher does use
arch('the repository check sees the user facade where it is used')
    ->expect(UserMatcher::class)
    ->toUse(User::class);
