<?php

declare(strict_types=1);

namespace Kitus\Response;

/**
 * Whether the SIREN contained in a French VAT number matches the SIREN of the
 * provided SIREN/SIRET.
 */
enum SirenMatch: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
    case Unknown = 'unknown';

    /**
     * A value added later by the API is read as Unknown.
     */
    public static function fromApi(string $value): self
    {
        return self::tryFrom($value) ?? self::Unknown;
    }
}
