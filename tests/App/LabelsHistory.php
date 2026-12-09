<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\App;

use ArchIM\Messaging\Republication\RepublishableHistory;

/** The history of a module of the application, re-published by the kernel. */
final class LabelsHistory
{
    public const string PUBLIC_NAME = 'public.labels.label_printed';

    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(['labels'], new self(), [self::PUBLIC_NAME]);
    }
}
