<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle;

use ArchIM\Messaging\ModuleAddresses;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\RuntimeSymfonyBundle\App\LabelsHistory;
use ArchIM\RuntimeSymfonyBundle\App\RuntimeKernel;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\AlreadyConnectedDbalConnectionFactory;
use Ecotone\Modelling\DistributedBus;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\AmqpTools\ConnectionConfig;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** The runtime bundle in a kernel without modules and without a database. */
final class ArchIMRuntimeBundleTest extends TestCase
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
    public function other_modules_are_reached_at_their_configured_addresses_or_at_their_names(): void
    {
        $addresses = self::container(new RuntimeKernel(['archim_runtime' => ['module_addresses' => ['party' => 'master_data']]]))->get(ModuleAddresses::class);

        self::assertInstanceOf(ModuleAddresses::class, $addresses);
        self::assertSame('master_data', $addresses->of('party'));
        self::assertSame('crm', $addresses->of('crm'));
    }

    #[Test]
    public function the_kernel_re_publishes_the_histories_of_its_modules(): void
    {
        $histories = self::container(new RuntimeKernel(services: ['labels.republishable_history' => [RepublishableHistory::class, [LabelsHistory::class, 'republishable'], [ArchIMRuntimeBundle::HISTORY_TAG]]]))->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame([LabelsHistory::PUBLIC_NAME], $histories->publicNames());
    }

    #[Test]
    public function a_kernel_without_histories_re_publishes_nothing(): void
    {
        $histories = self::container(new RuntimeKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame([], $histories->publicNames());
    }

    #[Test]
    public function the_event_store_and_the_outbox_use_the_configured_doctrine_connection(): void
    {
        $container = self::container(new RuntimeKernel([
            'doctrine' => ['dbal' => ['default_connection' => 'default', 'connections' => [
                'default' => ['url' => 'pgsql://archim:archim@localhost:55432/archim_test', 'server_version' => '18'],
                'events' => ['url' => 'pgsql://archim:archim@localhost:55432/archim_events', 'server_version' => '18'],
            ]]],
            'archim_runtime' => ['connection' => 'events'],
        ]));
        $factory = $container->get(DbalConnectionFactory::class);
        $events = $container->get('doctrine.dbal.events_connection');

        self::assertInstanceOf(AlreadyConnectedDbalConnectionFactory::class, $factory);
        self::assertInstanceOf(Connection::class, $events);
        self::assertSame($events, $factory->createContext()->getDbalConnection());
    }

    #[Test]
    public function ecotone_consumes_the_distributed_bus_at_the_kernel_s_service_name(): void
    {
        $kernel = new RuntimeKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();

        $consumers = self::console($kernel, ['command' => 'ecotone:list']);

        self::assertStringContainsString('master_data', $consumers);
        self::assertStringContainsString('archim.public_events', $consumers, 'the outbox of Messaging');
    }

    #[Test]
    public function a_consumer_deployed_later_is_given_the_history_by_a_console_command(): void
    {
        $kernel = new RuntimeKernel();
        $kernel->boot();

        self::assertStringContainsString('Re-publish the history', self::console($kernel, ['command' => 'list']));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function requiredBundles(): iterable
    {
        yield 'Ecotone' => [EcotoneSymfonyBundle::class, 'ecotone'];
        yield 'Doctrine' => [DoctrineBundle::class, 'doctrine'];
    }

    /** @param class-string $bundle */
    #[Test]
    #[DataProvider('requiredBundles')]
    public function the_bundles_it_configures_are_in_the_kernel(string $bundle, string $extension): void
    {
        $this->expectExceptionMessage(\sprintf('configures the kernel\'s %s: enable %s', $extension, $bundle));

        new RuntimeKernel(withoutBundles: [$bundle])->boot();
    }

    #[Test]
    public function the_distributed_bus_reaches_the_configured_broker(): void
    {
        $container = self::container(new RuntimeKernel(['archim_runtime' => ['amqp_dsn' => 'amqp://archim:archim@broker.example:5673/archim']]));
        $broker = $container->get(AmqpConnectionFactory::class);

        self::assertInstanceOf(AmqpConnectionFactory::class, $broker);
        $config = new \ReflectionProperty($broker, 'config')->getValue($broker);
        self::assertInstanceOf(ConnectionConfig::class, $config);
        self::assertSame(['broker.example', 5673], [$config->getHost(), $config->getPort()]);
        self::assertInstanceOf(DistributedBus::class, $container->get(DistributedBus::class), 'published from this kernel');
    }

    #[Test]
    public function a_kernel_has_a_service_name(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('archim_runtime.service_name');

        new RuntimeKernel(['archim_runtime' => ['service_name' => '']])->boot();
    }

    private static function container(RuntimeKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    /** @param array<string, mixed> $input */
    /** @return iterable<string, array{string}> */
    public static function prefixesOfNoApi(): iterable
    {
        yield 'the root' => ['/'];
        yield 'not a path' => ['party/v1'];
        yield 'two slashes' => ['//party'];
    }

    #[Test]
    #[DataProvider('prefixesOfNoApi')]
    public function a_prefix_of_an_api_is_a_path_below_the_root(string $prefix): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('A prefix of an API is a path below the root, such as /party/v1');

        new RuntimeKernel(['archim_runtime' => ['api_prefixes' => [$prefix]]])->boot();
    }

    private static function console(RuntimeKernel $kernel, array $input): string
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output));

        return $output->fetch();
    }
}
