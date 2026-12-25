<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

/**
 * What a person is told when this site refuses their sign-in.
 *
 * The route that receives the identity provider's response flashes the
 * refusal's reason to the session under `SESSION_KEY` and sends the person to
 * a page the site provides, where the `{{ sso:error }}` tag shows the message.
 */
final class RefusalNotice
{
    /**
     * The session key the refusal's reason is flashed under.
     */
    public const string SESSION_KEY = 'aether-sso.refused';

    /**
     * The message for a refusal, by its reason.
     *
     * @var array<string, string>
     */
    private const array MESSAGES = [
        SignInRefused::REGISTRATION_CLOSED => "This site has no account for you yet. Ask the site's administrator to add you.",
        SignInRefused::MISSING_EMAIL => 'Your account did not share an email address, so this site could not set up an account for you. Contact the IT help desk.',
        SignInRefused::DEACTIVATED => "Your account on this site is deactivated. Ask the site's administrator to restore it.",
        SignInRefused::DENIED_BY_POLICY => "This site does not allow you to sign in. Ask the site's administrator if you need access.",
    ];

    /**
     * The message for a reason the add-on does not know.
     */
    private const string FALLBACK = "Sign-in did not finish. Try again, or ask the site's administrator for help.";

    /**
     * The message to show for a refusal.
     *
     * @param  mixed  $reason  The flashed reason, one of `SignInRefused`'s constants, or null when nothing was refused.
     * @return ?string The message, or null when there is nothing to show.
     */
    public static function message(mixed $reason): ?string
    {
        if (! is_string($reason) || $reason === '') {
            return null;
        }

        return self::MESSAGES[$reason] ?? self::FALLBACK;
    }
}
