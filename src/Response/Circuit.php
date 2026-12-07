<?php

declare(strict_types=1);

namespace Kitus\Response;

use Kitus\Internal\Payload;

/**
 * The state of the circuit breaker of a source.
 *
 * The `state` is a free string: the list of states of a circuit breaker can
 * grow (e.g. a half-open state) without breaking the SDK.
 */
final class Circuit
{
    public function __construct(
        public readonly string $state,
        public readonly int $secondsUntilReopen,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'circuit');

        return new self(
            state: $payload->requireString('state'),
            secondsUntilReopen: $payload->requireInt('seconds_until_reopen'),
        );
    }
}
