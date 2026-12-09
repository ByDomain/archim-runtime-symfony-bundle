<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** A request that cannot be read; answered with `400` and `ProblemType::MALFORMED_REQUEST`. */
final class MalformedRequest extends BadRequestHttpException {}
