<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Installation;

use Assert\Assertion;
use Doctrine\DBAL\Connection;

/**
 * When each module of the kernel was installed (ADR 0026): from then on, what its deployment's configuration set up
 * at the installation is not applied again, so that what its administrators changed stays changed. A database without
 * a module's row is an installation of it from scratch. One table per kernel, whatever modules it runs, created by the
 * runtime's migration; a module's row is its own.
 */
final readonly class Installations
{
    public const string TABLE = 'archim_installations';

    public const string SCHEMA = 'CREATE TABLE ' . self::TABLE . ' (module TEXT PRIMARY KEY, installed_at TIMESTAMPTZ NOT NULL)';

    public function __construct(private Connection $connection) {}

    /** When the module was installed, in UTC; null while it is not. */
    public function installedAt(string $module): ?\DateTimeImmutable
    {
        $at = $this->connection->fetchOne('SELECT installed_at FROM ' . self::TABLE . ' WHERE module = ?', [self::named($module)]);

        return \is_string($at) ? new \DateTimeImmutable($at)->setTimezone(new \DateTimeZone('UTC')) : null;
    }

    /** The module is installed at that moment, unless it was already: the first installation stands. */
    public function installed(string $module, \DateTimeImmutable $at): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (module, installed_at) VALUES (?, ?) ON CONFLICT (module) DO NOTHING',
            [self::named($module), $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP')],
        );
    }

    private static function named(string $module): string
    {
        Assertion::notBlank($module, 'An installed module is named');

        return $module;
    }
}
