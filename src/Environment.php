<?php

declare(strict_types=1);

namespace Kitus;

use Kitus\Exception\InvalidArgumentException;

enum Environment: string
{
    case Live = 'live';
    case Sandbox = 'sandbox';

    /**
     * Infers the environment from an API token.
     *
     * A `test_` token targets the sandbox: no call reaches a real service.
     * A leading `<id>|` prefix (as displayed by Sanctum) is tolerated until
     * the format shown by the API is confirmed.
     *
     * @throws InvalidArgumentException when the token does not look like a Kitus token;
     *                                  the token itself is never included in the message
     */
    public static function fromToken(string $token): self
    {
        if (preg_match('/^(?:\d+\|)?(live|test)_[A-Za-z0-9]+$/', $token) !== 1) {
            throw new InvalidArgumentException('The API token must start with "live_" or "test_".');
        }

        $prefix = preg_replace('/^\d+\|/', '', $token) ?? $token;

        return str_starts_with($prefix, 'live_') ? self::Live : self::Sandbox;
    }
}
