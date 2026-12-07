<?php

declare(strict_types=1);

namespace Kitus\Http;

use JsonException;
use Kitus\ErrorCode;
use Kitus\Exception\ApiException;
use Kitus\Exception\AuthenticationException;
use Kitus\Exception\NetworkException;
use Kitus\Exception\NotFoundException;
use Kitus\Exception\RateLimitException;
use Kitus\Exception\UnavailableException;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Exception\ValidationException;
use Kitus\Exception\WrongEnvironmentException;
use Kitus\KitusClient;
use LogicException;

/**
 * Builds the API requests, sends them through a transport and decodes the responses.
 *
 * @internal
 */
final class ApiRequester
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly Transport $transport,
    ) {}

    /**
     * @param array<string, mixed>|null $body
     *
     * @throws LogicException              when the path does not start with "/"
     * @throws NetworkException            when the transport cannot complete the request
     * @throws UnexpectedResponseException when a response cannot be read (malformed, missing fields)
     * @throws ApiException                 for every non-2xx response (most specific subclass)
     */
    public function request(string $method, string $path, ?array $body = null): ApiResult
    {
        if ($path === '' || $path[0] !== '/') {
            throw new LogicException(sprintf('The API path must start with "/", got "%s".', $path));
        }

        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
            'User-Agent' => 'kitus-php/' . KitusClient::VERSION . ' PHP/' . PHP_VERSION,
        ];

        $encodedBody = null;

        if ($body !== null) {
            $encodedBody = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers['Content-Type'] = 'application/json';
        }

        $response = $this->transport->send(
            new TransportRequest($method, $this->baseUrl . $path, $headers, $encodedBody),
        );

        if ($response->status >= 200 && $response->status < 300) {
            return $this->decodeSuccess($response->status, $response->body);
        }

        return $this->decodeError($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'token' => self::maskToken($this->token),
            'transport' => $this->transport,
        ];
    }

    private static function maskToken(string $token): string
    {
        $prefix = preg_replace('/^\d+\|/', '', $token) ?? $token;

        return str_starts_with($prefix, 'live_') ? 'live_****' : 'test_****';
    }

    private function decodeSuccess(int $status, string $body): ApiResult
    {
        $decoded = self::decodeJson($body, $status);

        if (!is_array($decoded) || array_is_list($decoded) || !isset($decoded['data']) || !is_array($decoded['data'])) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API response (HTTP %d) must be a JSON object with a "data" array.', $status),
                $status,
            );
        }

        $environment = $decoded['environment'] ?? null;

        if ($environment !== null && !is_string($environment)) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API response (HTTP %d) must carry a string "environment" when present.', $status),
                $status,
            );
        }

        return new ApiResult($status, $decoded['data'], $environment);
    }

    /**
     * Reads a non-2xx response, strictly: every /api/* error answers with a
     * {"error": {"code", "message", "details"}} envelope. An unreadable or
     * malformed body is an UnexpectedResponseException, never a silent null.
     *
     * A 5xx is the exception: it can come from a proxy in front of the API
     * (an HTML body, an empty body, JSON without an envelope), which means
     * "service unavailable, retry later". A 5xx is always an
     * UnavailableException — with the envelope's code and details when it is
     * readable, or with no code when it is not.
     */
    private function decodeError(TransportResponse $response): never
    {
        $status = $response->status;

        if ($status >= 500 && $status <= 599) {
            $envelope = self::tryReadEnvelope($response->body);

            if ($envelope !== null) {
                $message = self::errorMessage($status, $envelope['message']);

                if ($envelope['code'] === ErrorCode::WRONG_ENVIRONMENT) {
                    throw new WrongEnvironmentException($message, $status, $envelope['code'], $envelope['details']);
                }

                throw new UnavailableException($message, $status, $envelope['code'], $envelope['details']);
            }

            throw new UnavailableException(sprintf('Kitus API error (HTTP %d)', $status), $status, null, []);
        }

        $decoded = self::decodeJson($response->body, $status);

        if (!is_array($decoded) || (count($decoded) > 0 && array_is_list($decoded))) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API error response (HTTP %d) must be a JSON object.', $status),
                $status,
            );
        }

        $error = $decoded['error'] ?? null;

        if (!is_array($error)) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API error response (HTTP %d) has no "error" object.', $status),
                $status,
            );
        }

        $code = $error['code'] ?? null;

        if (!is_string($code)) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API error response (HTTP %d) has no string "code".', $status),
                $status,
            );
        }

        $apiMessage = $error['message'] ?? null;

        if (!is_string($apiMessage)) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API error response (HTTP %d) has no string "message".', $status),
                $status,
            );
        }

        $details = $error['details'] ?? null;

        if (!is_array($details) || ($details !== [] && array_is_list($details))) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API error response (HTTP %d) has no object "details".', $status),
                $status,
            );
        }

        $message = self::errorMessage($status, $apiMessage);

        if ($code === ErrorCode::WRONG_ENVIRONMENT) {
            throw new WrongEnvironmentException($message, $status, $code, $details);
        }

        if ($status === 401) {
            throw new AuthenticationException($message, $status, $code, $details);
        }

        if ($status === 404) {
            throw new NotFoundException($message, $status, $code, $details);
        }

        if ($status === 422) {
            throw new ValidationException($message, $status, $code, $details);
        }

        if ($status === 429) {
            throw new RateLimitException(
                $message,
                $status,
                $code,
                $details,
                null,
                self::parseRetryAfter($response->header('Retry-After')),
            );
        }

        throw new ApiException($message, $status, $code, $details);
    }

    /**
     * Reads the {"error": {"code", "message", "details"}} envelope, tolerating
     * an unreadable body: returns null when anything is missing or malformed.
     *
     * @return array{code: string, message: string, details: array<string, mixed>}|null
     */
    private static function tryReadEnvelope(string $body): ?array
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($decoded) || (count($decoded) > 0 && array_is_list($decoded))) {
            return null;
        }

        $error = $decoded['error'] ?? null;

        if (!is_array($error)) {
            return null;
        }

        $code = $error['code'] ?? null;

        if (!is_string($code)) {
            return null;
        }

        $message = $error['message'] ?? null;

        if (!is_string($message)) {
            return null;
        }

        $details = $error['details'] ?? null;

        if (!is_array($details) || ($details !== [] && array_is_list($details))) {
            return null;
        }

        return ['code' => $code, 'message' => $message, 'details' => $details];
    }

    private static function errorMessage(int $status, string $apiMessage): string
    {
        $message = sprintf('Kitus API error (HTTP %d)', $status);

        if ($apiMessage !== '') {
            $message .= ': ' . self::truncateUtf8($apiMessage);
        }

        return $message;
    }

    private static function decodeJson(string $body, int $status): mixed
    {
        try {
            return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedResponseException(
                sprintf('The Kitus API response (HTTP %d) could not be read as JSON.', $status),
                $status,
                previous: $e,
            );
        }
    }

    /**
     * Truncates to at most 200 characters without splitting a UTF-8 sequence.
     *
     * Falls back to a byte truncation when the message is not valid UTF-8.
     */
    private static function truncateUtf8(string $message): string
    {
        if (preg_match('/^.{0,200}/us', $message, $matches) === 1) {
            return $matches[0];
        }

        return substr($message, 0, 200);
    }

    /**
     * The Retry-After header is only read when it contains a plain number of seconds.
     */
    private static function parseRetryAfter(?string $value): ?int
    {
        if ($value === null || !ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }
}
