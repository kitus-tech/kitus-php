<?php

declare(strict_types=1);

namespace Kitus\Response;

use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use ValueError;

/**
 * The state of the verification sources, as returned by GET /status.
 *
 * The `environment` is the environment of the API key that answered, as
 * documented by the contract at the top level of the response (a sibling of
 * "data"). It is null when the API does not answer one.
 */
final class Status
{
    /**
     * @param list<SourceStatus> $sources
     */
    public function __construct(
        public readonly array $sources,
        public readonly ?Environment $environment = null,
    ) {}

    /**
     * Hydrates the source statuses from the decoded "data" of GET /status,
     * which is a list of source status objects, plus the top-level
     * "environment" of the response.
     *
     * @param array<mixed> $data
     *
     * @internal
     */
    public static function fromList(array $data, ?string $environment = null): self
    {
        $sources = [];

        foreach ($data as $entry) {
            if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
                throw new UnexpectedResponseException(
                    'Invalid status: every source status must be a JSON object.',
                    null,
                );
            }

            $sources[] = SourceStatus::fromArray($entry);
        }

        return new self($sources, self::parseEnvironment($environment));
    }

    private static function parseEnvironment(?string $value): ?Environment
    {
        if ($value === null) {
            return null;
        }

        try {
            return Environment::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid status: field "environment" is unknown: "%s".', $value),
                null,
            );
        }
    }
}
