<?php

declare(strict_types=1);

namespace Kitus\Webhook;

use DateTimeImmutable;
use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Internal\Payload;
use Kitus\Response\Check;
use ValueError;

/**
 * A webhook delivery received from the Kitus API.
 *
 * The `id` is stable between the retries of the same delivery: use it to deduplicate.
 * The `type` is a free string (new types will be added) and `data` is the raw
 * payload as sent by the API.
 */
final class WebhookEvent
{
    public const CHECK_FINALIZED = 'check.finalized';

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly Environment $environment,
        public readonly DateTimeImmutable $createdAt,
        public readonly array $data,
    ) {}

    /**
     * Hydrates an event from the decoded body of a verified delivery.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'webhook event');

        $id = $payload->requireString('id');

        if (!str_starts_with($id, 'evt_')) {
            throw new UnexpectedResponseException(
                'Invalid webhook event: field "id" must start with "evt_".',
                null,
            );
        }

        return new self(
            id: $id,
            type: $payload->requireString('type'),
            environment: self::parseEnvironment($payload->requireString('environment')),
            createdAt: $payload->requireDate('created_at'),
            data: $payload->requireArray('data'),
        );
    }

    /**
     * The check carried by this event, or null when the event is not a check
     * event (e.g. an invoice event).
     *
     * @throws UnexpectedResponseException when the event is a check event but its data is not a valid check
     */
    public function check(): ?Check
    {
        if (!str_starts_with($this->type, 'check.')) {
            return null;
        }

        return Check::fromArray($this->data);
    }

    private static function parseEnvironment(string $value): Environment
    {
        try {
            return Environment::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid webhook event: field "environment" is unknown: "%s".', $value),
                null,
            );
        }
    }
}
