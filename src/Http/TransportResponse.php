<?php

declare(strict_types=1);

namespace Kitus\Http;

/**
 * The raw data of an HTTP response received, as seen by the SDK.
 */
final class TransportResponse
{
    /**
     * @var array<string, list<string>>
     */
    public readonly array $headers;

    /**
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public readonly int $status,
        array $headers,
        public readonly string $body,
    ) {
        $normalized = [];

        foreach ($headers as $name => $values) {
            $normalized[strtolower($name)] = $values;
        }

        $this->headers = $normalized;
    }

    /**
     * Returns the first value of a header, whatever the case of its name, or null when the header is absent.
     */
    public function header(string $name): ?string
    {
        $values = $this->headers[strtolower($name)] ?? null;

        return $values === null ? null : $values[0] ?? null;
    }
}
