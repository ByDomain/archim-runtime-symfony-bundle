<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Ecotone\Messaging\Support\ConcurrencyException;

/**
 * A change an HTTP API makes, carried out again when the event store refused it because the aggregate changed
 * meanwhile (another request of the same party, say). Each attempt runs in a transaction of its own and sees what the
 * other request did, so only a change that is safe to repeat is passed here. When every attempt is refused, the
 * request is answered `409 conflict`, to be repeated by the client.
 */
final class ConcurrentChange
{
    public const int ATTEMPTS = 3;
    public const string REPEAT = 'The resource was changed concurrently; repeat the request';

    /**
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    public static function retried(\Closure $change, int $attempts = self::ATTEMPTS): mixed
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $change();
            } catch (ConcurrencyException $refused) {
                if ($attempt >= $attempts) {
                    throw new Conflict(self::REPEAT, $refused);
                }
            }
        }
    }
}
