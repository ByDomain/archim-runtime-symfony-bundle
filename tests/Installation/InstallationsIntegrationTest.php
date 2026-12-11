<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Installation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** On PostgreSQL, in a transaction rolled back after each test, so that the table of a migrated database is left alone. */
#[Group('integration')]
final class InstallationsIntegrationTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $dsn = getenv('DATABASE_DSN');
        $this->connection = DriverManager::getConnection(new DsnParser(['pgsql' => 'pdo_pgsql'])->parse(\is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql://archim:archim@localhost:55432/archim_test'));
        $this->connection->beginTransaction();
        // a session in another zone, as a database server's may be: the moment is still answered in UTC
        $this->connection->executeStatement("SET LOCAL TIME ZONE 'Europe/Warsaw'");
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . Installations::TABLE);
        $this->connection->executeStatement(Installations::SCHEMA);
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->connection->close();
    }

    #[Test]
    public function a_module_is_installed_once_at_its_first_installation(): void
    {
        $installations = new Installations($this->connection);
        self::assertNull($installations->installedAt('access'), 'a module is not installed on a database from scratch');

        $installations->installed('access', new \DateTimeImmutable('2026-12-11T15:00:00.123456+01:00'));
        $installations->installed('access', new \DateTimeImmutable('2026-12-12T09:00:00+00:00'));

        self::assertEquals(new \DateTimeImmutable('2026-12-11T14:00:00.123456+00:00'), $installations->installedAt('access'), 'the first installation stands');
        self::assertSame('+00:00', $installations->installedAt('access')?->format('P'), 'in UTC');
        self::assertNull($installations->installedAt('party'), 'each module is installed on its own');
    }

    #[Test]
    public function a_module_is_named(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Installations($this->connection)->installed('', new \DateTimeImmutable());
    }
}
