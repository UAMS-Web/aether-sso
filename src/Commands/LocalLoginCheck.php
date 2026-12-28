<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;
use Statamic\Facades\User;
use UAMSWeb\Aether\Sso\SignIn\Deactivation;
use UAMSWeb\Aether\Sso\SignIn\LocalLogin;
use UAMSWeb\Aether\Sso\SignIn\LocalSignInPolicy;

/**
 * Reports whether a user can still sign in with a password under the
 * `local_login` setting, so an operator can confirm a way back in before
 * restricting password sign-in, and after the identity provider goes down.
 *
 * It runs on the server, so only someone who can already reach the site's
 * configuration can ask.
 */
#[Description('Report whether a user can still sign in with a password')]
#[Signature('aether-sso:local-login {email : The email address the user signs in with}')]
final class LocalLoginCheck extends Command
{
    use RunsInPlease;

    /**
     * Report the setting in force, and what it means for the user.
     *
     * @param  LocalSignInPolicy  $policy  Decides who may sign in with a password.
     * @return int Success when the user can sign in with a password, failure otherwise.
     */
    public function handle(LocalSignInPolicy $policy): int
    {
        // Report the setting in force
        $setting = LocalLogin::enforced();
        $this->line('Single sign-on: '.(config('aether-sso.enabled') === true ? 'on' : 'off'));
        $this->line('Password sign-in allowed for: '.$setting->value);

        // Find the user
        $email = $this->argument('email');
        $user = is_string($email) ? User::findByEmail($email) : null;
        if (! is_string($email) || $user === null) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }

        // A deactivated user is refused every sign-in, whatever the setting allows
        if (Deactivation::marks($user)) {
            $this->warn("{$email} is deactivated and cannot sign in.");

            return self::FAILURE;
        }

        if (! $policy->allows($user, $setting)) {
            $this->warn("{$email} cannot sign in with a password. They sign in through single sign-on.");

            return self::FAILURE;
        }

        $this->info("{$email} can sign in with a password.");

        return self::SUCCESS;
    }
}
