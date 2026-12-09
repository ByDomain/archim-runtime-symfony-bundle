<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

/**
 * What the HTTP APIs of ArchIM's modules share. A route of a module's API carries the default `_archim_api: true`;
 * its errors are then answered as `application/problem+json` (RFC 9457) by `ProblemListener`. The application's own
 * routes, without it, keep the kernel's error handling.
 */
final class HttpApi
{
    /** The route default that marks a route of a module's HTTP API. */
    public const string ROUTE_DEFAULT = '_archim_api';

    /** The defaults of a route of a module's HTTP API. */
    public const array DEFAULTS = [self::ROUTE_DEFAULT => true];

    /** How every moment leaves an API: UTC with microseconds and the offset. */
    public const string MOMENT_FORMAT = 'Y-m-d\TH:i:s.uP';

    public static function moment(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new \DateTimeZone('UTC'))->format(self::MOMENT_FORMAT);
    }

    public static function optionalMoment(?\DateTimeImmutable $moment): ?string
    {
        return $moment === null ? null : self::moment($moment);
    }
}
