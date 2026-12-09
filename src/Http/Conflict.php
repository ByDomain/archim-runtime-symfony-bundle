<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A request at odds with what the module already holds, such as registering again under an identifier taken by
 * something else; answered with `409` and `ProblemType::CONFLICT`. Nothing was changed.
 */
final class Conflict extends ConflictHttpException {}
