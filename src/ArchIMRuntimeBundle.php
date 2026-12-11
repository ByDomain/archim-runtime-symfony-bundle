<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Infrastructure\Converter\ValidityConverter;
use ArchIM\Messaging\ModuleAddresses;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\Recoverability\ErrorHandlingConfig;
use ArchIM\Messaging\Reply\ReplySender;
use ArchIM\Messaging\Republication\PublicEventRepublication;
use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\RuntimeSymfonyBundle\Http\HealthController;
use ArchIM\RuntimeSymfonyBundle\Http\ProblemListener;
use ArchIM\RuntimeSymfonyBundle\Installation\Installations;
use ArchIM\RuntimeSymfonyBundle\Republication\KernelHistories;
use ArchIM\RuntimeSymfonyBundle\Republication\RepublishCommand;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Ecotone\Dbal\AlreadyConnectedDbalConnectionFactory;
use Ecotone\Dbal\DbalConnection;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\Dbal\DbalConnectionFactory;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * What every ArchIM module needs in a Symfony kernel, once per kernel whatever modules it runs (ADR 0024): the
 * kernel's Ecotone (its service name, the event store and the outbox on the kernel's Doctrine connection, the
 * Distributed Bus over AMQP), Messaging, the addresses of other modules, the histories its modules re-publish, the
 * errors of the modules' HTTP APIs as `application/problem+json`, the kernel's health and readiness, whose routes
 * the application imports from `@ArchIMRuntimeBundle/config/routes.php`, and when each of its modules was installed
 * (`Installations`, ADR 0026), with its migration.
 *
 * ```yaml
 * archim_runtime:
 *     service_name: party            # the kernel's address on the Distributed Bus
 *     connection: default            # the Doctrine DBAL connection of the event store and the outbox
 *     amqp_dsn: '%env(AMQP_DSN)%'
 *     module_addresses:              # modules this kernel sends to, when not at their own name
 *         party: master_data
 * ```
 */
final class ArchIMRuntimeBundle extends AbstractBundle
{
    /** The kernel's Doctrine connection (`archim_runtime.connection`), for the shared bundles' own tables. */
    public const string CONNECTION = 'archim_runtime.connection';

    /** Tag of a module's `RepublishableHistory` service; the kernel re-publishes every tagged history. */
    public const string HISTORY_TAG = 'archim.republishable_history';

    protected string $extensionAlias = 'archim_runtime';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('service_name')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('connection')->defaultValue('default')->cannotBeEmpty()->end()
                ->scalarNode('amqp_dsn')->isRequired()->cannotBeEmpty()->end()
                ->arrayNode('module_addresses')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('module')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('api_prefixes')
                    ->info('Path prefixes of the modules\' HTTP APIs, prepended by their bundles: errors under them are problems, also those the router raises before a route matched')
                    ->scalarPrototype()
                        ->cannotBeEmpty()
                        ->validate()
                            ->ifTrue(static fn(mixed $prefix): bool => !\is_string($prefix) || preg_match('~^/[^/]~', $prefix) !== 1)
                            ->thenInvalid('A prefix of an API is a path below the root, such as /party/v1: %s')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        foreach (['ecotone' => EcotoneSymfonyBundle::class, 'doctrine' => DoctrineBundle::class] as $extension => $bundle) {
            if (!$builder->hasExtension($extension)) {
                throw new \LogicException(\sprintf('%s configures the kernel\'s %s: enable %s in the kernel', self::class, $extension, $bundle));
            }
        }
        $ecotone = [
            'namespaces' => ['ArchIM\Messaging', 'ArchIM\Infrastructure\Converter', 'ArchIM\RuntimeSymfonyBundle\Ecotone'],
            'defaultErrorChannel' => ErrorHandlingConfig::ERROR_CHANNEL,
        ];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $ecotone['serviceName'] = $config['service_name'] ?? $ecotone['serviceName'] ?? null;
        }
        // checked here, not by the configuration tree: Ecotone's extension, loaded first, would refuse it less clearly
        if (!\is_string($ecotone['serviceName'] ?? null) || $ecotone['serviceName'] === '') {
            throw new InvalidConfigurationException('archim_runtime.service_name: the kernel\'s address on the Distributed Bus, for example the name of the module it runs, is required');
        }
        $builder->prependExtensionConfig('ecotone', $ecotone);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\RuntimeSymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{service_name: string, connection: string, amqp_dsn: string, module_addresses: array<string, string>, api_prefixes: list<string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->defaults()->autowire();

        $services->set(DbalConnectionFactory::class, AlreadyConnectedDbalConnectionFactory::class)
            ->factory([DbalConnection::class, 'create'])
            ->args([new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']))]);
        $services->set(AmqpConnectionFactory::class)->args([['dsn' => $config['amqp_dsn']]]);

        // read by the modules' bundles and by the application, so kept even when no service of this kernel uses it
        $services->set(ModuleAddresses::class)->args([$config['module_addresses']])->public();
        $services->set(RepublishableHistories::class)
            ->factory([KernelHistories::class, 'of'])
            ->args([new TaggedIteratorArgument(self::HISTORY_TAG)]);

        foreach ([PublicEventOutbox::class, PublicEventRepublication::class, RepublishedPublicEventReceiver::class, ReplySender::class, JsonArrayConverter::class, ValidityConverter::class] as $class) {
            $services->set($class);
        }
        $services->set(RepublishCommand::class)->tag('console.command');
        $services->alias(self::CONNECTION, \sprintf('doctrine.dbal.%s_connection', $config['connection']));
        $services->set(Installations::class)->args([new Reference(self::CONNECTION)]);

        $services->set(ProblemListener::class)
            ->args([array_values(array_unique($config['api_prefixes']))])
            ->tag('kernel.event_listener', ['event' => 'kernel.exception', 'method' => 'clientError', 'priority' => ProblemListener::CLIENT_ERROR_PRIORITY])
            ->tag('kernel.event_listener', ['event' => 'kernel.exception', 'method' => 'serverError', 'priority' => ProblemListener::SERVER_ERROR_PRIORITY]);
        $services->set(HealthController::class)
            ->args([new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection'])), new Reference(AmqpConnectionFactory::class), new Reference('logger')])
            ->tag('controller.service_arguments');
    }
}
