<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\App;

use Psr\Log\AbstractLogger;

/** The kernel's logger in tests: keeps what was logged, writes nothing. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    public function log(mixed $level, \Stringable|string $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
