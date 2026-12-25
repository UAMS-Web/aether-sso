<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Closure;

/**
 * Marks the one login that single sign-on makes, so the `local_login`
 * restriction lets it through and refuses every other way in.
 */
final class SingleSignOnLogin
{
    /**
     * Whether single sign-on is logging a user in right now.
     */
    // A property default holds no executable line, so coverage reports its mutant as uncovered,
    // although a default of true lets every login through, which three refusal tests in LocalSignInTest catch.
    // @pest-mutate-ignore: FalseToTrue
    private bool $active = false;

    /**
     * Log a user in as single sign-on.
     *
     * @param  Closure(): void  $login  Logs the user in through the guard.
     */
    public function during(Closure $login): void
    {
        $this->active = true;
        try {
            $login();
        } finally {
            $this->active = false;
        }
    }

    /**
     * Whether the login happening now is single sign-on's.
     *
     * @return bool True inside `during()`.
     */
    public function active(): bool
    {
        return $this->active;
    }
}
