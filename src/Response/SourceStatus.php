<?php

declare(strict_types=1);

namespace Kitus\Response;

use DateTimeImmutable;
use Kitus\Internal\Payload;

/**
 * The state of one (source, country) pair, as returned by GET /status.
 *
 * The `source` is a free string: new sources can be added without breaking
 * the SDK.
 */
final class SourceStatus
{
    public function __construct(
        public readonly string $source,
        public readonly string $country,
        public readonly ?DateTimeImmutable $lastSuccessAt,
        public readonly ?DateTimeImmutable $lastFailureAt,
        public readonly ?Circuit $circuit,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'source status');

        $circuit = $payload->optionalArray('circuit');

        return new self(
            source: $payload->requireString('source'),
            country: $payload->requireString('country'),
            lastSuccessAt: $payload->optionalDate('last_success_at'),
            lastFailureAt: $payload->optionalDate('last_failure_at'),
            circuit: $circuit === [] ? null : Circuit::fromArray($circuit),
        );
    }
}
