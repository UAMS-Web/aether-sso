<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Identity;

use RuntimeException;

/**
 * More than one Statamic user holds the same object identifier, so a sign-in
 * cannot tell which person it is and is blocked until someone resolves it.
 *
 * The message names the identifier and the count, and no other personal data.
 */
final class ObjectIdentifierConflict extends RuntimeException
{
    /**
     * @param  string  $objectId  The identifier more than one user holds.
     * @param  int  $userCount  How many users hold it.
     */
    public function __construct(public readonly string $objectId, public readonly int $userCount)
    {
        parent::__construct(sprintf('%d users hold object identifier %s; sign-in is blocked until one remains.', $userCount, $objectId));
    }
}
