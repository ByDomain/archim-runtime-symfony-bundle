<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Republication;

use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Messaging\Republication\RepublishableHistory;

/** The histories of the modules in the kernel: every service tagged `archim.republishable_history`. */
final class KernelHistories
{
    /** @param iterable<RepublishableHistory> $histories */
    public static function of(iterable $histories): RepublishableHistories
    {
        return new RepublishableHistories(...array_values([...$histories]));
    }
}
