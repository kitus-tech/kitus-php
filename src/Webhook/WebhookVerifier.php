<?php

declare(strict_types=1);

namespace Kitus\Webhook;

use InvalidArgumentException;
use JsonException;
use Kitus\Exception\SignatureVerificationException;
use Kitus\Exception\UnexpectedResponseException;

/**
 * Verifies Kitus webhook deliveries and decodes them into WebhookEvent objects.
 *
 * The signature is the lowercase hexadecimal HMAC-SHA256 of
 * `"<X-Kitus-Timestamp>.<raw body>"` computed with the webhook secret.
 */
final class WebhookVerifier
{
    private readonly string $secret;

    private readonly int $toleranceSeconds;

    public function __construct(string $secret, int $toleranceSeconds = 300)
    {
        if ($secret === '') {
            throw new InvalidArgumentException('The webhook secret must not be empty.');
        }

        if ($toleranceSeconds < 1) {
            throw new InvalidArgumentException('The webhook timestamp tolerance must be at least 1 second.');
        }

        $this->secret = $secret;
        $this->toleranceSeconds = $toleranceSeconds;
    }

    /**
     * Verifies a delivery and decodes its body.
     *
     * The payload must be the raw request body exactly as received,
     * e.g. `file_get_contents('php://input')` — never a re-encoded one
     * (`json_encode($_POST)`, pretty-printed JSON, …), the signature is
     * computed over the raw bytes.
     *
     * @throws SignatureVerificationException when the timestamp is invalid, outside the tolerance window, or the signature does not match
     * @throws UnexpectedResponseException    when the body is not a valid event
     */
    public function verify(string $payload, string $signature, string $timestamp, ?int $now = null): WebhookEvent
    {
        if ($timestamp === '' || !ctype_digit($timestamp)) {
            throw new SignatureVerificationException('The X-Kitus-Timestamp header is not a valid Unix timestamp.');
        }

        if (!hash_equals(hash_hmac('sha256', $timestamp . '.' . $payload, $this->secret), strtolower($signature))) {
            throw new SignatureVerificationException('The X-Kitus-Signature header does not match the payload.');
        }

        if (abs(($now ?? time()) - (int) $timestamp) > $this->toleranceSeconds) {
            throw new SignatureVerificationException('The X-Kitus-Timestamp header is outside the tolerance window.');
        }

        return self::decode($payload);
    }

    /**
     * Verifies a delivery from the request headers and decodes its body.
     *
     * @param array<string, string|list<string>> $headers request headers, e.g. from `getallheaders()`
     *                                                    or from a PSR-7 message (`getHeaders()`)
     *
     * @throws SignatureVerificationException when a header is missing, the timestamp is invalid, outside the tolerance window, or the signature does not match
     * @throws UnexpectedResponseException    when the body is not a valid event
     */
    public function verifyFromHeaders(string $payload, array $headers, ?int $now = null): WebhookEvent
    {
        $timestamp = self::header($headers, 'X-Kitus-Timestamp');

        if ($timestamp === null) {
            throw new SignatureVerificationException('The X-Kitus-Timestamp header is missing.');
        }

        $signature = self::header($headers, 'X-Kitus-Signature');

        if ($signature === null) {
            throw new SignatureVerificationException('The X-Kitus-Signature header is missing.');
        }

        return $this->verify($payload, $signature, $timestamp, $now);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'secret' => '****',
            'toleranceSeconds' => $this->toleranceSeconds,
        ];
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return is_array($value) ? ($value[0] ?? null) : $value;
            }
        }

        return null;
    }

    /**
     * Decodes a verified body into an event.
     */
    private static function decode(string $payload): WebhookEvent
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedResponseException('The webhook body is not readable JSON.', null, previous: $e);
        }

        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new UnexpectedResponseException('The webhook body must be a JSON object.', null);
        }

        return WebhookEvent::fromArray($decoded);
    }
}
