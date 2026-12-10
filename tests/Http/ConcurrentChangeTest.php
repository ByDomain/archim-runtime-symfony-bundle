<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Ecotone\Messaging\Support\ConcurrencyException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConcurrentChangeTest extends TestCase
{
    #[Test]
    public function a_change_refused_for_a_concurrent_one_is_carried_out_again(): void
    {
        $attempts = 0;

        $result = ConcurrentChange::retried(static function () use (&$attempts): string {
            if (++$attempts < ConcurrentChange::ATTEMPTS) {
                throw new ConcurrencyException('Concurrent modification');
            }

            return 'changed';
        });

        self::assertSame('changed', $result);
        self::assertSame(3, $attempts);
    }

    #[Test]
    public function a_change_refused_at_every_attempt_is_a_conflict_to_repeat(): void
    {
        $attempts = 0;
        $refused = new ConcurrencyException('Concurrent modification');

        try {
            ConcurrentChange::retried(static function () use (&$attempts, $refused): never {
                ++$attempts;

                throw $refused;
            });
            self::fail('No conflict');
        } catch (Conflict $conflict) {
            self::assertSame(ConcurrentChange::REPEAT, $conflict->getMessage());
            self::assertSame($refused, $conflict->getPrevious());
        }
        self::assertSame(3, $attempts);
    }

    #[Test]
    public function any_other_failure_is_not_carried_out_again(): void
    {
        $attempts = 0;

        $this->expectException(\DomainException::class);
        try {
            ConcurrentChange::retried(static function () use (&$attempts): never {
                ++$attempts;

                throw new \DomainException('Refused');
            });
        } finally {
            self::assertSame(1, $attempts);
        }
    }
}
