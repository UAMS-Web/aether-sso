<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\SignIn;

/**
 * One sign-in this site started: the identifier the identity provider's
 * response carries back, where the person goes once signed in, and when the
 * request was made.
 */
final readonly class SignInRequest
{
    /**
     * @param  string  $id  The request identifier, sent to the identity provider and returned in its response.
     * @param  string  $returnPath  Where the person is sent once signed in, already validated.
     * @param  int  $createdAt  When the request was made, as a Unix timestamp.
     */
    public function __construct(
        public string $id,
        public string $returnPath,
        public int $createdAt,
    ) {}
}
