<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

/**
 * Decides where a person may be sent once signed in.
 *
 * The return path arrives from the browser, so anyone can set it: an
 * unchecked one turns the sign-in into an open redirect. A path on this site
 * is accepted, and so is an absolute URL whose host is on the `allowed_hosts`
 * list; anything else sends the person to the home page.
 */
final readonly class ReturnPathValidator
{
    /**
     * Where a refused return path sends the person.
     */
    public const string HOME = '/';

    /**
     * @param  list<string>  $allowedHosts  The hosts, lower-cased, an absolute return URL may name.
     */
    public function __construct(
        private array $allowedHosts,
    ) {}

    /**
     * Build the validator from the `allowed_hosts` setting.
     *
     * @param  array<string, mixed>  $config  The add-on's settings, as `config('aether-sso')` returns them.
     * @return self The validator those settings describe.
     */
    public static function fromConfig(array $config): self
    {
        // Read the hosts, trimmed and lower-cased; an empty one matches nothing, since a URL is compared only once it names a host
        $hosts = [];
        foreach (is_array($config['allowed_hosts'] ?? null) ? $config['allowed_hosts'] : [] as $host) {
            if (is_string($host)) {
                $hosts[] = mb_strtolower(trim($host));
            }
        }

        return new self($hosts);
    }

    /**
     * The return path to use for a requested one.
     *
     * @param  mixed  $target  The return path the browser asked for.
     * @return string The requested path when it is safe, otherwise the home page.
     */
    public function validate(mixed $target): string
    {
        if (! is_string($target)) {
            return self::HOME;
        }

        // Refuse backslashes, whitespace and control characters, which browsers read as a slash or strip; invalid UTF-8 is refused too
        if (preg_match('/[\\\\\s\x00-\x1F\x7F]/u', $target) !== 0) {
            return self::HOME;
        }

        // Take a path on this site, but not a protocol-relative URL
        if (str_starts_with($target, '/')) {
            return str_starts_with($target, '//') ? self::HOME : $target;
        }

        // Refuse anything else that is not an absolute URL naming a scheme and a host, an empty string or an unparsable URL included
        $parts = parse_url($target);
        if (! isset($parts['scheme'], $parts['host'])) {
            return self::HOME;
        }

        // Refuse a scheme other than the web's
        if (! in_array(mb_strtolower($parts['scheme']), ['https', 'http'], true)) {
            return self::HOME;
        }

        // Refuse credentials, which make a host read as a user name; parse_url sets a user, empty or not, whenever a password is given
        if (isset($parts['user'])) {
            return self::HOME;
        }

        // Take the URL only when its host is allowed
        return in_array(mb_strtolower($parts['host']), $this->allowedHosts, true) ? $target : self::HOME;
    }
}
