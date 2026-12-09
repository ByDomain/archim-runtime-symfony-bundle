<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

/**
 * The `type` of the problems every module's HTTP API answers with. Stable: a client may branch on them. A module adds
 * its own types for its own domain errors.
 */
final class ProblemType
{
    /** The request cannot be read: not a JSON object, a required field missing, a field of the wrong type. `400`. */
    public const string MALFORMED_REQUEST = 'https://archim.bydomain/problem/malformed-request';

    /** The resource named by the path does not exist. `404`. */
    public const string NOT_FOUND = 'https://archim.bydomain/problem/not-found';

    /** The request is at odds with what the module already holds; nothing was changed. `409`. */
    public const string CONFLICT = 'https://archim.bydomain/problem/conflict';

    /** A value the module does not accept, for example an empty name. `422`. */
    public const string INVALID_VALUE = 'https://archim.bydomain/problem/invalid-value';

    /** The module refused the change: it breaks one of its rules. `422`. */
    public const string REFUSED = 'https://archim.bydomain/problem/refused';

    /** The service cannot serve requests now: a dependency is down. `503`. */
    public const string NOT_READY = 'https://archim.bydomain/problem/not-ready';
}
