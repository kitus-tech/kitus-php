<?php

declare(strict_types=1);

namespace Kitus\Internal;

use DateTimeImmutable;
use Kitus\Exception\UnexpectedResponseException;
use Throwable;

/**
 * Wraps a decoded JSON object with a context name used in the error messages,
 * and exposes typed accessors to its fields.
 *
 * A missing or mistyped field raises an UnexpectedResponseException with a
 * null HTTP status: the payload is hydrated by the SDK, not decoded from a
 * response envelope the requester could have attributed a status to.
 *
 * @internal
 */
final class Payload
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly array $data,
        private readonly string $context,
    ) {}

    /**
     * @throws UnexpectedResponseException when the field is missing or not a non-empty string
     */
    public function requireString(string $field): string
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        if (!is_string($value) || $value === '') {
            throw $this->error($field, 'must be a non-empty string');
        }

        return $value;
    }

    /**
     * @throws UnexpectedResponseException when the field is present but not a string
     */
    public function optionalString(string $field): ?string
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw $this->error($field, 'must be a string');
        }

        return $value;
    }

    /**
     * @throws UnexpectedResponseException when the field is missing or not an integer
     */
    public function requireInt(string $field): int
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        if (!is_int($value)) {
            throw $this->error($field, 'must be an integer');
        }

        return $value;
    }

    /**
     * @throws UnexpectedResponseException when the field is missing or not a boolean
     */
    public function requireBool(string $field): bool
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        if (!is_bool($value)) {
            throw $this->error($field, 'must be a boolean');
        }

        return $value;
    }

    /**
     * A JSON object: an associative array, or an empty one (`{}` decodes to `[]`).
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedResponseException when the field is missing or not a JSON object
     */
    public function requireArray(string $field): array
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->error($field, 'must be a JSON object');
        }

        return $value;
    }

    /**
     * A JSON object: an associative array, or an empty one (`{}` decodes to `[]`).
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedResponseException when the field is present but not a JSON object
     */
    public function optionalArray(string $field): array
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            return [];
        }

        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->error($field, 'must be a JSON object');
        }

        return $value;
    }

    /**
     * @return list<mixed>
     *
     * @throws UnexpectedResponseException when the field is missing or not a JSON array
     */
    public function requireList(string $field): array
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw $this->error($field, 'must be a JSON array');
        }

        return $value;
    }

    /**
     * @throws UnexpectedResponseException when the field is missing or not a readable ISO 8601 date
     */
    public function requireDate(string $field): DateTimeImmutable
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            throw $this->error($field, 'is missing');
        }

        return self::parseDate($this->context, $field, $value);
    }

    /**
     * @throws UnexpectedResponseException when the field is present but not a readable ISO 8601 date
     */
    public function optionalDate(string $field): ?DateTimeImmutable
    {
        $value = $this->data[$field] ?? null;

        if ($value === null) {
            return null;
        }

        return self::parseDate($this->context, $field, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->data;
    }

    private function error(string $field, string $problem): UnexpectedResponseException
    {
        return new UnexpectedResponseException(
            sprintf('Invalid %s: field "%s" %s.', $this->context, $field, $problem),
            null,
        );
    }

    private static function parseDate(string $context, string $field, mixed $value): DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            throw new UnexpectedResponseException(
                sprintf('Invalid %s: field "%s" must be a non-empty string.', $context, $field),
                null,
            );
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable $e) {
            // The date parser throws DateTimeParseException or a plain Exception
            // on PHP 8.1/8.2 and DateError subclasses on PHP 8.3+.
            throw new UnexpectedResponseException(
                sprintf('Invalid %s: field "%s" is not a readable ISO 8601 date.', $context, $field),
                null,
                previous: $e,
            );
        }
    }
}
