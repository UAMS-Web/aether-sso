<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

/**
 * Who may still sign in to this site any way but single sign-on, the
 * `local_login` setting.
 */
enum LocalLogin: string
{
    case Everyone = 'everyone';
    case Super = 'super';
    case Nobody = 'nobody';

    /**
     * The setting a value names, or `super` for any other value.
     *
     * An unknown value restricts sign-in rather than leaving it open, so a
     * mistyped setting does not quietly keep every password working, and still
     * lets a super user in to put it right.
     *
     * @param  mixed  $value  The `local_login` setting.
     * @return self The setting to enforce.
     */
    public static function fromSetting(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom(mb_strtolower(trim($value))) ?? self::Super) : self::Super;
    }

    /**
     * The setting to enforce now: `everyone` while single sign-on is off, so
     * that no one is shut out of a site they cannot reach any other way.
     *
     * @return self The setting to enforce.
     */
    public static function enforced(): self
    {
        return config('aether-sso.enabled') === true ? self::fromSetting(config('aether-sso.local_login')) : self::Everyone;
    }
}
