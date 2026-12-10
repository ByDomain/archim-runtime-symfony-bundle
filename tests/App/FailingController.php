<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\App;

use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Ecotone\Messaging\Support\ConcurrencyException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Fails the way it is told to, on a route of an API and on a route of the application. */
final class FailingController
{
    public const string SECRET = 'connection to 10.0.0.5 refused';

    public function __invoke(string $failure): never
    {
        throw match ($failure) {
            'malformed' => new MalformedRequest('name is required'),
            'not-found' => new NotFoundHttpException('Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is not registered'),
            'conflict' => new Conflict('Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is already registered with other data'),
            'http' => new MethodNotAllowedHttpException(['GET'], 'not this way'),
            'invalid' => new \InvalidArgumentException('Unknown role name: owner'),
            'refused' => new \DomainException('Registered Identifier PESEL is not allowed.'),
            'concurrent' => new ConcurrencyException('Expected version 3, got 4'),
            default => new \RuntimeException(self::SECRET),
        };
    }
}
