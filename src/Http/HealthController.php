<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Doctrine\DBAL\Connection;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Health and readiness of the kernel, public (ADR 0016). `/health` answers while PHP serves requests; `/ready` only
 * when the kernel's database and broker can be reached. Neither says why a dependency is down: that is logged, as a
 * warning.
 */
final readonly class HealthController
{
    public function __construct(
        private Connection $connection,
        private AmqpConnectionFactory $broker,
        private LoggerInterface $logger,
    ) {}

    public function health(): JsonResponse
    {
        return new JsonResponse(['status' => 'up']);
    }

    public function readiness(): Response
    {
        $checks = ['database' => $this->database(), 'broker' => $this->broker()];
        if (\in_array('down', $checks, true)) {
            $down = array_keys(array_filter($checks, static fn(string $state): bool => $state === 'down'));

            return new Problem(Response::HTTP_SERVICE_UNAVAILABLE, ProblemType::NOT_READY, 'Not ready', \sprintf('Down: %s', implode(', ', $down)), ['checks' => $checks])->response();
        }

        return new JsonResponse(['status' => 'ready', 'checks' => $checks]);
    }

    private function database(): string
    {
        try {
            $this->connection->executeQuery('SELECT 1')->fetchOne();

            return 'up';
        } catch (\Throwable $down) {
            return $this->down('database', $down);
        }
    }

    private function broker(): string
    {
        try {
            // the context connects lazily; closing it opens its channel, and so the connection, first
            $this->broker->createContext()->close();

            return 'up';
        } catch (\Throwable $down) {
            return $this->down('broker', $down);
        }
    }

    private function down(string $dependency, \Throwable $reason): string
    {
        $this->logger->warning('Not ready: the {dependency} cannot be reached', ['dependency' => $dependency, 'exception' => $reason]);

        return 'down';
    }
}
