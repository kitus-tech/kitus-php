<?php

declare(strict_types=1);

namespace Kitus\Response;

use Kitus\Internal\Payload;

/**
 * The consistency notes of a combined check. They never block the result.
 */
final class Consistency
{
    public function __construct(
        public readonly SirenMatch $sirenMatch,
        public readonly NameMatch $nameMatch,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'consistency');

        return new self(
            sirenMatch: SirenMatch::fromApi($payload->requireString('siren_match')),
            nameMatch: NameMatch::fromApi($payload->requireString('name_match')),
        );
    }
}
