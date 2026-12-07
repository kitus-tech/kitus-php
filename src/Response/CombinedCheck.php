<?php

declare(strict_types=1);

namespace Kitus\Response;

use Kitus\Internal\Payload;

/**
 * The result of the combined VAT + company verification: the two checks and
 * the consistency notes.
 */
final class CombinedCheck
{
    public function __construct(
        public readonly Check $vat,
        public readonly Check $company,
        public readonly Consistency $consistency,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'combined check');

        return new self(
            vat: Check::fromArray($payload->requireArray('vat')),
            company: Check::fromArray($payload->requireArray('company')),
            consistency: Consistency::fromArray($payload->requireArray('consistency')),
        );
    }
}
