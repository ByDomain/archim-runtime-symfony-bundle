<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use ArchIM\RuntimeSymfonyBundle\App\RuntimeKernel;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[Group('integration')]
final class ReadinessIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    #[Test]
    public function the_kernel_is_ready_once_its_database_and_broker_can_be_reached(): void
    {
        $response = self::readiness(self::amqpDsn());

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(['status' => 'ready', 'checks' => ['database' => 'up', 'broker' => 'up']], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_kernel_is_not_ready_while_one_of_its_dependencies_is_down(): void
    {
        $response = self::readiness('amqp://archim:archim@127.0.0.1:1');

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([
            'type' => ProblemType::NOT_READY,
            'title' => 'Not ready',
            'status' => 503,
            'detail' => 'Down: broker',
            'checks' => ['database' => 'up', 'broker' => 'down'],
        ], json_decode((string) $response->getContent(), true));
    }

    private static function readiness(string $amqpDsn): Response
    {
        $kernel = new RuntimeKernel([
            'doctrine' => ['dbal' => ['url' => getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test', 'server_version' => '18']],
            'archim_runtime' => ['amqp_dsn' => $amqpDsn],
        ]);
        $kernel->boot();

        return $kernel->handle(Request::create('/ready'));
    }

    private static function amqpDsn(): string
    {
        return getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672';
    }
}
