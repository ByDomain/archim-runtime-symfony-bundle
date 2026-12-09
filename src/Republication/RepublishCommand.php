<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Republication;

use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishPublicEvents;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The post-deploy step of a consumer deployed later (ADR 0010), run on the owner's kernel once the consumer runs: the
 * owner's history of the named public events goes to the outbox channel `archim.republication`, then to the consumer.
 */
#[AsCommand('archim:republish', 'Re-publish the history of public events to a consumer deployed later')]
final class RepublishCommand extends Command
{
    public function __construct(private readonly RepublicationGateway $republication)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('consumer', InputArgument::REQUIRED, 'The service name of the consumer\'s kernel')
            ->addArgument('public-names', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'The public events it needs, e.g. public.party.person_registered');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $consumer */
        $consumer = $input->getArgument('consumer');
        /** @var list<string> $publicNames */
        $publicNames = $input->getArgument('public-names');

        $this->republication->republish(new RepublishPublicEvents($consumer, $publicNames));
        $output->writeln(\sprintf('Stored for %s in the outbox channel archim.republication; run its forwarder.', $consumer));

        return Command::SUCCESS;
    }
}
