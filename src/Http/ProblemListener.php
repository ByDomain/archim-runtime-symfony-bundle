<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Answers the errors of a module's HTTP API as `application/problem+json`: those of a route with `HttpApi::DEFAULTS`,
 * and those the router raises before any route matched (no route at that path, or not with that method) under a
 * module's prefix (`archim_runtime.api_prefixes`). Other routes and paths are left to the kernel. A client's error
 * (`4xx`) is answered before the kernel logs errors: it is the client's to fix, not an incident. A server's error is
 * answered after the kernel logged it, and before its error controller renders one.
 */
final readonly class ProblemListener
{
    /** Before the kernel's `ErrorListener::logKernelException` (priority 0). */
    public const int CLIENT_ERROR_PRIORITY = 64;

    /** After the kernel logged the error, before its `ErrorListener::onKernelException` (priority -128). */
    public const int SERVER_ERROR_PRIORITY = -64;

    /** The router's own detail of a path with no route repeats the request's absolute URL; this one does not. */
    public const string NO_ROUTE = 'No resource at this path';

    /** @var list<string> without a trailing slash */
    private array $apiPrefixes;

    /** @param list<string> $apiPrefixes */
    public function __construct(array $apiPrefixes = [])
    {
        $this->apiPrefixes = array_map(static fn(string $prefix): string => rtrim($prefix, '/'), $apiPrefixes);
    }

    public function clientError(ExceptionEvent $event): void
    {
        $problem = $this->problem($event);
        if ($problem !== null && $problem->status < 500) {
            $event->setResponse($problem->response());
        }
    }

    public function serverError(ExceptionEvent $event): void
    {
        $problem = $this->problem($event);
        if ($problem !== null) {
            $event->setResponse($problem->response());
        }
    }

    private function problem(ExceptionEvent $event): ?Problem
    {
        $request = $event->getRequest();
        if (!$this->ofAnApi($request)) {
            return null;
        }
        $error = $event->getThrowable();
        if (!$request->attributes->has('_route') && $error instanceof NotFoundHttpException) {
            $error = new NotFoundHttpException(self::NO_ROUTE, $error);
        }

        return Problem::of($error);
    }

    private function ofAnApi(Request $request): bool
    {
        if ($request->attributes->has('_route')) {
            return $request->attributes->get(HttpApi::ROUTE_DEFAULT) === true;
        }
        $path = $request->getPathInfo();

        return array_any($this->apiPrefixes, static fn(string $prefix): bool => $path === $prefix || str_starts_with($path, $prefix . '/'));
    }
}
