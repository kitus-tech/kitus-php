<?php

declare(strict_types=1);

namespace Kitus\Http;

/**
 * The raw data of an HTTP request to send, as seen by the transport.
 */
final class TransportRequest
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly ?string $body = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $headers = [];

        foreach ($this->headers as $name => $value) {
            $headers[$name] = strtolower($name) === 'authorization' ? 'Bearer ****' : $value;
        }

        return [
            'method' => $this->method,
            'url' => $this->url,
            'headers' => $headers,
            'body' => $this->body,
        ];
    }
}
