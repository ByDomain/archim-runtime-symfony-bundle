<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Migrations;

use ArchIM\RuntimeSymfonyBundle\Installation\Installations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Runtime: when each module of the kernel was installed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(Installations::SCHEMA);
    }
}
