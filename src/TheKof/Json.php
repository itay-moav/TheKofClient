<?php

declare(strict_types=1);

namespace TheKof;

use TheKof\Exception\InvalidResponseException;

/**
 * Reads typed values from decoded JSON. A value that is missing or has another type is null, so a field that
 * SurveyMonkey changes or adds does not break the whole item.
 *
 * @internal
 */
final readonly class Json
{
    public function __construct(public \stdClass $data) {}

    /**
     * @throws InvalidResponseException an item without an id is of no use
     */
    public function id(string $name = 'id'): int
    {
        return $this->int($name) ?? throw InvalidResponseException::missing($name);
    }

    /**
     * SurveyMonkey sends most ids as strings.
     */
    public function int(string $name): ?int
    {
        $value = $this->data->{$name} ?? null;
        $int = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

        return $int === false ? null : $int;
    }

    public function string(string $name): ?string
    {
        $value = $this->data->{$name} ?? null;

        return is_string($value) ? $value : null;
    }

    public function bool(string $name): ?bool
    {
        $value = $this->data->{$name} ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * SurveyMonkey's dates are in UTC, also when they do not say so.
     */
    public function date(string $name): ?\DateTimeImmutable
    {
        $value = $this->string($name) ?? '';
        try {
            return preg_match('/^\d{4}-\d\d-\d\d/', $value) !== 1 ? null : new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\DateMalformedStringException) {
            return null;
        }
    }

    public function object(string $name): ?self
    {
        $value = $this->data->{$name} ?? null;

        return $value instanceof \stdClass ? new self($value) : null;
    }

    /**
     * @return list<self> without the values that are not objects
     */
    public function objects(string $name): array
    {
        $value = $this->data->{$name} ?? null;
        $objects = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if ($item instanceof \stdClass) {
                $objects[] = new self($item);
            }
        }

        return $objects;
    }

    /**
     * @return array<array-key, string>|null null if it is not an object. The keys are strings, or integers if they look like one
     */
    public function strings(string $name): ?array
    {
        // Some servers send an empty object as an empty list.
        $object = ($this->data->{$name} ?? null) === [] ? new self(new \stdClass()) : $this->object($name);

        return $object === null ? null : array_map(
            static fn(mixed $value): string => is_scalar($value) ? (string) $value : '',
            get_object_vars($object->data),
        );
    }
}
