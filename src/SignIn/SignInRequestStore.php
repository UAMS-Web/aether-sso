<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Keeps each sign-in request on the server until the identity provider's
 * response comes back for it.
 *
 * The provider returns the person by a cross-site POST, which carries no
 * `SameSite=Lax` session cookie, so the request cannot live in the session. It
 * lives in the cache under its identifier, for a short time, and is deleted on
 * the first read so a response can be used once.
 */
final readonly class SignInRequestStore
{
    /**
     * How long a request stays readable, in seconds.
     */
    public const int LIFETIME_SECONDS = 600;

    /**
     * The prefix of each request's cache key.
     */
    public const string KEY_PREFIX = 'aether-sso:sign-in-request:';

    /**
     * @param  Repository  $cache  The cache the requests are kept in.
     */
    public function __construct(
        private Repository $cache,
    ) {}

    /**
     * Start a sign-in request and keep it for its lifetime.
     *
     * The identifier opens with an underscore because a SAML request identifier
     * must not open with a digit, and carries 160 random bits.
     *
     * @param  string  $returnPath  Where the person goes once signed in, already validated.
     * @return SignInRequest The request kept.
     */
    public function create(string $returnPath): SignInRequest
    {
        // Make an unguessable identifier and note the time
        $request = new SignInRequest('_'.bin2hex(random_bytes(20)), $returnPath, Carbon::now()->getTimestamp());

        // Keep the request until it expires
        $this->cache->put(self::KEY_PREFIX.$request->id, [
            'return_path' => $request->returnPath,
            'created_at' => $request->createdAt,
        ], self::LIFETIME_SECONDS);

        return $request;
    }

    /**
     * Read a request once, deleting it.
     *
     * @param  string  $id  The request identifier the response carries.
     * @return SignInRequest|null The request, or null when it is unknown, expired or already read.
     */
    public function pull(string $id): ?SignInRequest
    {
        $key = self::KEY_PREFIX.$id;
        $stored = $this->cache->get($key);

        // Use the request only when this read's delete removed it, so two reads at once cannot both have it
        if (! $this->cache->forget($key)) {
            return null;
        }

        // Refuse an entry this store did not write
        if (! is_array($stored) || ! is_string($stored['return_path'] ?? null) || ! is_int($stored['created_at'] ?? null)) {
            return null;
        }

        return new SignInRequest($id, $stored['return_path'], $stored['created_at']);
    }
}
