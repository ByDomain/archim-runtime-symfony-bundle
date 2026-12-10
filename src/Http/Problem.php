<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Ecotone\Messaging\Support\ConcurrencyException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** A problem details object (RFC 9457), answered as `application/problem+json`. */
final readonly class Problem
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /**
     * @param array<string, mixed>  $extensions members next to the standard ones
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $type,
        public string $title,
        public ?string $detail = null,
        public array $extensions = [],
        public array $headers = [],
    ) {}

    /**
     * What a module's API answers when handling a request failed. Only the problems a client can act on carry the
     * exception's message; anything else is a `500` without details, logged by the kernel.
     */
    public static function of(\Throwable $error): self
    {
        return match (true) {
            $error instanceof MalformedRequest => new self(Response::HTTP_BAD_REQUEST, ProblemType::MALFORMED_REQUEST, 'Malformed request', $error->getMessage()),
            $error instanceof NotFoundHttpException => new self(Response::HTTP_NOT_FOUND, ProblemType::NOT_FOUND, 'Not found', $error->getMessage()),
            $error instanceof Conflict => new self(Response::HTTP_CONFLICT, ProblemType::CONFLICT, 'Conflict', $error->getMessage()),
            // a change not passed through ConcurrentChange, refused because the aggregate changed meanwhile
            $error instanceof ConcurrencyException => new self(Response::HTTP_CONFLICT, ProblemType::CONFLICT, 'Conflict', ConcurrentChange::REPEAT),
            $error instanceof HttpExceptionInterface => new self($error->getStatusCode(), 'about:blank', self::title($error->getStatusCode()), headers: $error->getHeaders()),
            $error instanceof \InvalidArgumentException => new self(Response::HTTP_UNPROCESSABLE_ENTITY, ProblemType::INVALID_VALUE, 'Invalid value', $error->getMessage()),
            $error instanceof \DomainException => new self(Response::HTTP_UNPROCESSABLE_ENTITY, ProblemType::REFUSED, 'Refused', $error->getMessage()),
            default => new self(Response::HTTP_INTERNAL_SERVER_ERROR, 'about:blank', self::title(Response::HTTP_INTERNAL_SERVER_ERROR)),
        };
    }

    public function response(): JsonResponse
    {
        $body = ['type' => $this->type, 'title' => $this->title, 'status' => $this->status];
        if ($this->detail !== null && $this->detail !== '') {
            $body['detail'] = $this->detail;
        }

        return new JsonResponse([...$body, ...$this->extensions], $this->status, ['Content-Type' => self::CONTENT_TYPE, ...$this->headers]);
    }

    private static function title(int $status): string
    {
        return Response::$statusTexts[$status] ?? 'Error';
    }
}
