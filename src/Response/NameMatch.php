<?php

declare(strict_types=1);

namespace Kitus\Response;

/**
 * How well the names of the two checks of a combined check match.
 * Never blocks the result.
 */
enum NameMatch: string
{
    case Exact = 'exact';
    case Partial = 'partial';
    case None = 'none';
    case Unknown = 'unknown';

    /**
     * A value added later by the API is read as Unknown.
     */
    public static function fromApi(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
