<?php

declare(strict_types=1);

namespace Kitus\Tests\Support;

use JsonException;
use LogicException;

/**
 * Loads the JSON fixtures from tests/Fixtures.
 */
final class Fixtures
{
    /**
     * @return array<string, mixed>
     */
    public static function object(string $name): array
    {
        $decoded = self::decode($name);

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new LogicException(sprintf('The fixture "%s" must be a JSON object.', $name));
        }

        return $decoded;
    }

    /**
     * @return list<mixed>
     */
    public static function list(string $name): array
    {
        $decoded = self::decode($name);

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new LogicException(sprintf('The fixture "%s" must be a JSON list.', $name));
        }

        return $decoded;
    }

    private static function decode(string $name): mixed
    {
        $path = __DIR__ . '/../Fixtures/' . $name . '.json';
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new LogicException(sprintf('The fixture "%s" cannot be read.', $name));
        }

        try {
            return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new LogicException(sprintf('The fixture "%s" is not readable JSON.', $name), previous: $e);
        }
    }
}
