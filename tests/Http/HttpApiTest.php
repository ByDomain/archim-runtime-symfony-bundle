<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use ArchIM\RuntimeSymfonyBundle\App\FailingController;
use ArchIM\RuntimeSymfonyBundle\App\RecordingLogger;
use ArchIM\RuntimeSymfonyBundle\App\RuntimeKernel;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Errors of a module's HTTP API, health and readiness, through a kernel with no database or broker it can reach. */
final class HttpApiTest extends TestCase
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

    /** @return iterable<string, array{string, int, string, string, ?string}> */
    public static function failures(): iterable
    {
        yield 'malformed request' => ['malformed', 400, ProblemType::MALFORMED_REQUEST, 'Malformed request', 'name is required'];
        yield 'not found' => ['not-found', 404, ProblemType::NOT_FOUND, 'Not found', 'Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is not registered'];
        yield 'conflict' => ['conflict', 409, ProblemType::CONFLICT, 'Conflict', 'Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is already registered with other data'];
        yield 'another HTTP error' => ['http', 405, 'about:blank', 'Method Not Allowed', null];
        yield 'invalid value' => ['invalid', 422, ProblemType::INVALID_VALUE, 'Invalid value', 'Unknown role name: owner'];
        yield 'refused' => ['refused', 422, ProblemType::REFUSED, 'Refused', 'Registered Identifier PESEL is not allowed.'];
        yield 'a change refused for a concurrent one' => ['concurrent', 409, ProblemType::CONFLICT, 'Conflict', ConcurrentChange::REPEAT];
        yield 'anything else' => ['crash', 500, 'about:blank', 'Internal Server Error', null];
    }

    #[Test]
    #[DataProvider('failures')]
    public function an_error_of_an_api_is_a_problem(string $failure, int $status, string $type, string $title, ?string $detail): void
    {
        $response = self::handle(new RuntimeKernel(), '/labels/v1/failures/' . $failure);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame(Problem::CONTENT_TYPE, $response->headers->get('Content-Type'));
        $expected = ['type' => $type, 'title' => $title, 'status' => $status] + ($detail === null ? [] : ['detail' => $detail]);
        self::assertSame($expected, json_decode((string) $response->getContent(), true));
    }

    /** @return iterable<string, array{string, string, int, ?string, ?string}> */
    public static function routerErrors(): iterable
    {
        yield 'no route at the path' => ['GET', '/labels/v1/nothing', 404, null, ProblemListener::NO_ROUTE];
        yield 'the prefix alone' => ['GET', '/labels/v1', 404, null, ProblemListener::NO_ROUTE];
        yield 'not with that method' => ['POST', '/labels/v1/failures/crash', 405, 'GET', null];
    }

    #[Test]
    #[DataProvider('routerErrors')]
    public function an_error_the_router_raises_under_an_api_s_prefix_is_a_problem(string $method, string $uri, int $status, ?string $allow, ?string $detail): void
    {
        $kernel = new RuntimeKernel();
        $kernel->boot();

        $response = $kernel->handle(Request::create($uri, $method));

        self::assertSame($status, $response->getStatusCode());
        self::assertSame(Problem::CONTENT_TYPE, $response->headers->get('Content-Type'));
        $problem = json_decode((string) $response->getContent(), true);
        self::assertSame($status, $problem['status'] ?? null);
        self::assertSame($detail, $problem['detail'] ?? null);
        self::assertSame($allow, $response->headers->get('Allow'));
    }

    /** @return iterable<string, array{string}> */
    public static function pathsOutsideTheApis(): iterable
    {
        yield 'the application\'s' => ['/app/nothing'];
        yield 'one only starting like a prefix' => ['/labels/v10/nothing'];
    }

    #[Test]
    #[DataProvider('pathsOutsideTheApis')]
    public function an_error_the_router_raises_elsewhere_is_left_to_the_kernel(string $uri): void
    {
        $response = self::handle(new RuntimeKernel(), $uri);

        self::assertSame(404, $response->getStatusCode());
        self::assertNotSame(Problem::CONTENT_TYPE, $response->headers->get('Content-Type'));
    }

    #[Test]
    public function a_problem_keeps_the_headers_of_the_http_error(): void
    {
        $response = self::handle(new RuntimeKernel(), '/labels/v1/failures/http');

        self::assertSame('GET', $response->headers->get('Allow'));
    }

    #[Test]
    public function an_unexpected_error_does_not_reach_the_client(): void
    {
        $response = self::handle(new RuntimeKernel(), '/labels/v1/failures/crash');

        self::assertStringNotContainsString(FailingController::SECRET, (string) $response->getContent());
    }

    #[Test]
    public function a_client_s_error_is_not_logged(): void
    {
        $kernel = new RuntimeKernel();

        self::handle($kernel, '/labels/v1/failures/invalid');

        self::assertSame([], self::errorsLogged($kernel));
    }

    #[Test]
    public function a_server_s_error_is_logged_before_it_is_answered(): void
    {
        $kernel = new RuntimeKernel();

        self::handle($kernel, '/labels/v1/failures/crash');

        $records = self::errorsLogged($kernel);
        self::assertCount(1, $records);
        self::assertSame('critical', $records[0]['level']);
        self::assertStringContainsString(FailingController::SECRET, $records[0]['message']);
    }

    #[Test]
    public function an_error_of_the_application_s_own_route_is_left_to_the_kernel(): void
    {
        $response = self::handle(new RuntimeKernel(), '/app/failures/invalid');

        self::assertSame(500, $response->getStatusCode());
        self::assertNotSame(Problem::CONTENT_TYPE, $response->headers->get('Content-Type'));
    }

    #[Test]
    public function the_kernel_is_healthy_whatever_its_dependencies(): void
    {
        $response = self::handle(self::unreachable(), '/health');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'up'], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function the_kernel_is_not_ready_while_its_database_and_broker_cannot_be_reached(): void
    {
        $response = self::handle(self::unreachable(), '/ready');

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(Problem::CONTENT_TYPE, $response->headers->get('Content-Type'));
        self::assertSame([
            'type' => ProblemType::NOT_READY,
            'title' => 'Not ready',
            'status' => 503,
            'detail' => 'Down: database, broker',
            'checks' => ['database' => 'down', 'broker' => 'down'],
        ], json_decode((string) $response->getContent(), true));
    }

    #[Test]
    public function why_the_kernel_is_not_ready_is_logged(): void
    {
        $kernel = self::unreachable();

        self::handle($kernel, '/ready');

        $logger = $kernel->getContainer()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);
        $warnings = array_values(array_filter($logger->records, static fn(array $record): bool => $record['level'] === 'warning'));
        self::assertSame(['Not ready: the {dependency} cannot be reached', 'Not ready: the {dependency} cannot be reached'], array_column($warnings, 'message'));
        self::assertSame(['database', 'broker'], array_column(array_column($warnings, 'context'), 'dependency'));
        self::assertContainsOnlyInstancesOf(\Throwable::class, array_column(array_column($warnings, 'context'), 'exception'));
    }

    private static function unreachable(): RuntimeKernel
    {
        return new RuntimeKernel([
            'doctrine' => ['dbal' => ['url' => 'pgsql://archim:archim@127.0.0.1:1/archim_test', 'server_version' => '18']],
            'archim_runtime' => ['amqp_dsn' => 'amqp://archim:archim@127.0.0.1:1'],
        ]);
    }

    /** @return list<array{level: mixed, message: string, context: array<mixed>}> what was logged at the level `error` or above */
    private static function errorsLogged(RuntimeKernel $kernel): array
    {
        $logger = $kernel->getContainer()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);

        return array_values(array_filter($logger->records, static fn(array $record): bool => \in_array($record['level'], ['error', 'critical', 'alert', 'emergency'], true)));
    }

    private static function handle(RuntimeKernel $kernel, string $uri): Response
    {
        $kernel->boot();

        return $kernel->handle(Request::create($uri));
    }
}
