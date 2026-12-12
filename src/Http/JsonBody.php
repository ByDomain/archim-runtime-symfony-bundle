<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The JSON object a request carries, read field by field. A field that is missing where it is required, or of the
 * wrong type, makes the request malformed (`400`); whether its value is acceptable is for the module to decide.
 */
final readonly class JsonBody
{
    /** @param array<string, mixed> $fields */
    private function __construct(private array $fields, private string $path) {}

    public static function of(Request $request): self
    {
        try {
            $fields = json_decode($request->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $invalid) {
            throw new MalformedRequest(\sprintf('The body is not JSON: %s', $invalid->getMessage()), $invalid);
        }
        if (!\is_array($fields) || ($fields !== [] && array_is_list($fields))) {
            throw new MalformedRequest('The body is not a JSON object');
        }

        /** @var array<string, mixed> $fields */
        return new self($fields, '');
    }

    /**
     * Fields read from elsewhere in the request, such as its path, checked as if they came in its body.
     *
     * @param array<string, mixed> $fields
     */
    public static function fromFields(array $fields): self
    {
        return new self($fields, '');
    }

    public function string(string $key): string
    {
        return $this->optionalString($key) ?? throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
    }

    public function optionalString(string $key): ?string
    {
        $value = $this->fields[$key] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw new MalformedRequest(\sprintf('%s must be a string', $this->name($key)));
        }

        return $value;
    }

    /**
     * A required list of strings: an empty list is one, a missing field or null is not.
     *
     * @return list<string>
     */
    public function requiredStrings(string $key): array
    {
        if (($this->fields[$key] ?? null) === null) {
            throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        }

        return $this->strings($key);
    }

    /** @return list<string> an empty list when the field is missing */
    public function strings(string $key): array
    {
        return array_map(function (mixed $value, int $index) use ($key): string {
            if (!\is_string($value)) {
                throw new MalformedRequest(\sprintf('%s[%d] must be a string', $this->name($key), $index));
            }

            return $value;
        }, $list = $this->list($key), array_keys($list));
    }

    /** A required whole number; a number with a fraction, or one written as a string, cannot be read. */
    public function int(string $key): int
    {
        $value = $this->fields[$key] ?? throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        if (!\is_int($value)) {
            throw new MalformedRequest(\sprintf('%s must be a whole number', $this->name($key)));
        }

        return $value;
    }

    /** A whole number, or null; the field is required either way, so that a client says which it means. */
    public function intOrNull(string $key): ?int
    {
        if (!\array_key_exists($key, $this->fields)) {
            throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        }
        $value = $this->fields[$key];
        if ($value !== null && !\is_int($value)) {
            throw new MalformedRequest(\sprintf('%s must be a whole number or null', $this->name($key)));
        }

        return $value;
    }

    /** A required true or false. */
    public function bool(string $key): bool
    {
        $value = $this->fields[$key] ?? throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        if (!\is_bool($value)) {
            throw new MalformedRequest(\sprintf('%s must be true or false', $this->name($key)));
        }

        return $value;
    }

    /** @return list<int> an empty list when the field is missing */
    public function ints(string $key): array
    {
        return array_map(function (mixed $value, int $index) use ($key): int {
            if (!\is_int($value)) {
                throw new MalformedRequest(\sprintf('%s[%d] must be a whole number', $this->name($key), $index));
            }

            return $value;
        }, $list = $this->list($key), array_keys($list));
    }

    /**
     * The fields as they were sent, for an object whose keys are data rather than names the API defines (the values
     * of features by their names, for example).
     *
     * @return array<string, mixed>
     */
    public function entries(): array
    {
        return $this->fields;
    }

    /**
     * A required object, read with its place in the body. An empty JSON array reads as an empty object: a body decoded
     * into PHP arrays cannot tell `[]` from `{}`.
     */
    public function object(string $key): self
    {
        $value = $this->fields[$key] ?? throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new MalformedRequest(\sprintf('%s must be an object', $this->name($key)));
        }

        /** @var array<string, mixed> $value */
        return new self($value, $this->name($key));
    }

    /**
     * A required list of objects: an empty list is one, a missing field or null is not.
     *
     * @return list<self>
     */
    public function requiredObjects(string $key): array
    {
        if (($this->fields[$key] ?? null) === null) {
            throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
        }

        return $this->objects($key);
    }

    /** @return list<self> an empty list when the field is missing */
    public function objects(string $key): array
    {
        return array_map(function (mixed $value, int $index) use ($key): self {
            $name = \sprintf('%s[%d]', $this->name($key), $index);
            if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
                throw new MalformedRequest(\sprintf('%s must be an object', $name));
            }

            /** @var array<string, mixed> $value */
            return new self($value, $name);
        }, $list = $this->list($key), array_keys($list));
    }

    /** A required moment with its offset, converted to UTC where it enters the module. */
    public function moment(string $key): \DateTimeImmutable
    {
        return $this->optionalMoment($key) ?? throw new MalformedRequest(\sprintf('%s is required', $this->name($key)));
    }

    /** A moment with its offset, converted to UTC where it enters the module; `null` when the field is missing. */
    public function optionalMoment(string $key): ?\DateTimeImmutable
    {
        $value = $this->optionalString($key);
        if ($value === null) {
            return null;
        }
        $moment = self::parsed(HttpApi::MOMENT_FORMAT, $value) ?? self::parsed(\DATE_ATOM, $value);
        if ($moment === null) {
            throw new MalformedRequest(\sprintf('%s must be a moment with its offset, for example 2026-12-01T10:00:00+00:00', $this->name($key)));
        }

        return $moment->setTimezone(new \DateTimeZone('UTC'));
    }

    /** A moment that exists: PHP rolls a day or an hour out of range over, and reports it only as a warning. */
    private static function parsed(string $format, string $value): ?\DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat($format, $value);
        $problems = \DateTimeImmutable::getLastErrors();

        return $moment === false || $problems !== false ? null : $moment;
    }

    /** @return list<mixed> */
    private function list(string $key): array
    {
        $value = $this->fields[$key] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            throw new MalformedRequest(\sprintf('%s must be a list', $this->name($key)));
        }

        return $value;
    }

    private function name(string $key): string
    {
        return $this->path === '' ? $key : $this->path . '.' . $key;
    }
}
