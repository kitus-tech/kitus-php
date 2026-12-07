<?php

declare(strict_types=1);

namespace Kitus\Http;

/**
 * The decoded payload of a successful API response.
 *
 * @internal
 */
final class ApiResult
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        public readonly int $status,
        public readonly array $data,
        public readonly ?string $environment = null,
    ) {}
}
