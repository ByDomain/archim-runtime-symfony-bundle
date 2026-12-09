<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Ecotone;

use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Messaging\Attribute\ServiceContext;

/**
 * The Ecotone configuration a kernel has once (ADR 0024): every gateway and command in a database transaction on the
 * kernel's connection, the event store on that connection, and the Distributed Bus over AMQP, publishing and
 * consuming on `distributed_<service name>`. Messaging's outbox and error handling are its own service contexts.
 */
final class RuntimeContext
{
    #[ServiceContext]
    public function database(): DbalConfiguration
    {
        return DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true);
    }

    #[ServiceContext]
    public function eventStore(): EventSourcingConfiguration
    {
        return EventSourcingConfiguration::createWithDefaults();
    }

    /** @return list<AmqpDistributedBusConfiguration> */
    #[ServiceContext]
    public function distributedBus(): array
    {
        return [AmqpDistributedBusConfiguration::createPublisher(), AmqpDistributedBusConfiguration::createConsumer()];
    }
}
