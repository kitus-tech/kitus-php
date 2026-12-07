<?php

declare(strict_types=1);

namespace Kitus;

use Kitus\Exception\AuthenticationException;
use Kitus\Exception\InvalidArgumentException;
use Kitus\Exception\NotFoundException;
use Kitus\Exception\RateLimitException;
use Kitus\Exception\UnavailableException;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Exception\ValidationException;
use Kitus\Exception\WrongEnvironmentException;
use Kitus\Http\ApiRequester;
use Kitus\Http\Psr18Transport;
use Kitus\Http\Transport;
use Kitus\Response\Check;
use Kitus\Response\CombinedCheck;
use Kitus\Response\Status;

final class KitusClient
{
    public const VERSION = '0.1.0';

    private readonly string $baseUrl;

    private readonly Environment $environment;

    private readonly string $token;

    private readonly ApiRequester $apiRequester;

    public function __construct(string $baseUrl, string $token, ?Transport $transport = null)
    {
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
        $this->environment = Environment::fromToken($token);
        $this->token = $token;
        $this->apiRequester = new ApiRequester($this->baseUrl, $token, $transport ?? new Psr18Transport());
    }

    public function environment(): Environment
    {
        return $this->environment;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Verifies a VAT number.
     *
     * A 202 answer returns the check with `final` false and a `pending`
     * status: the result can still change and will arrive later through a
     * webhook or getCheck(). An `unavailable` status is a normal answer,
     * never an error.
     *
     * With `proof` true, the API requires a proof of self-liquidation in
     * the name of the company: only a cached answer obtained with this
     * company's own VAT number is accepted, otherwise a real call is made —
     * and an in-flight call yields a `pending` answer where a verdict-only
     * answer would have come from the cache.
     *
     * @throws WrongEnvironmentException   when the token does not belong to this environment
     * @throws AuthenticationException     on HTTP 401
     * @throws ValidationException         on HTTP 422
     * @throws RateLimitException          on HTTP 429
     * @throws UnavailableException        on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable check
     */
    public function vat(string $vat, bool $fresh = false, bool $proof = false): Check
    {
        $body = ['vat' => $vat];

        if ($fresh) {
            $body['fresh'] = true;
        }

        if ($proof) {
            $body['proof'] = true;
        }

        $result = $this->apiRequester->request('POST', '/api/v1/vat/check', $body);

        return Check::fromArray($result->data);
    }

    /**
     * Returns the last `valid` check of a VAT number within the window, or
     * null when there is none (HTTP 404).
     *
     * With `proof` true, only checks obtained with this company's own VAT
     * number are considered: a 404 is then "no proof of the company in the
     * window", never a verdict from another company's check. Note that
     * `proof` can trigger a real verification where a verdict-only read
     * would have come from the cache, and so surface a `pending` answer.
     *
     * @throws WrongEnvironmentException   when the token does not belong to this environment
     * @throws AuthenticationException     on HTTP 401
     * @throws ValidationException         on HTTP 422
     * @throws RateLimitException          on HTTP 429
     * @throws UnavailableException        on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable check
     */
    public function lastValidVat(string $vat, ?int $maxAgeDays = null, bool $proof = false): ?Check
    {
        $body = ['vat' => $vat];

        if ($maxAgeDays !== null) {
            $body['max_age_days'] = $maxAgeDays;
        }

        if ($proof) {
            $body['proof'] = true;
        }

        try {
            $result = $this->apiRequester->request('POST', '/api/v1/vat/last-valid', $body);
        } catch (NotFoundException) {
            return null;
        }

        return Check::fromArray($result->data);
    }

    /**
     * Verifies a company identifier.
     *
     * A 202 answer returns the check with `final` false and a `pending`
     * status: the result can still change and will arrive later through a
     * webhook or getCheck(). A `not_supported` status for a known country
     * without source is a normal answer, never an error.
     *
     * @throws WrongEnvironmentException   when the token does not belong to this environment
     * @throws AuthenticationException     on HTTP 401
     * @throws ValidationException         on HTTP 422
     * @throws RateLimitException          on HTTP 429
     * @throws UnavailableException        on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable check
     */
    public function company(string $country, string $id): Check
    {
        $result = $this->apiRequester->request(
            'POST',
            '/api/v1/company/check',
            ['country' => $country, 'id' => $id],
        );

        return Check::fromArray($result->data);
    }

    /**
     * Runs the combined VAT + company verification with consistency notes.
     *
     * A 202 answer returns the combined check while at least one check is
     * still pending: the result can still change and will arrive later
     * through a webhook or getCheck().
     *
     * With `proof` true, the VAT check requires a proof of self-liquidation
     * in the name of the company (see `vat()`): it applies only to the VAT
     * check, not the company check, which carries no consultation number.
     *
     * @throws WrongEnvironmentException   when the token does not belong to this environment
     * @throws AuthenticationException     on HTTP 401
     * @throws ValidationException         on HTTP 422
     * @throws RateLimitException          on HTTP 429
     * @throws UnavailableException        on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable combined check
     */
    public function check(string $vat, string $companyCountry, string $companyId, bool $fresh = false, bool $proof = false): CombinedCheck
    {
        $body = [
            'vat' => $vat,
            'company' => ['country' => $companyCountry, 'id' => $companyId],
        ];

        if ($fresh) {
            $body['fresh'] = true;
        }

        if ($proof) {
            $body['proof'] = true;
        }

        $result = $this->apiRequester->request('POST', '/api/v1/check', $body);

        return CombinedCheck::fromArray($result->data);
    }

    /**
     * Reads the current state of a check, final or still pending (202).
     *
     * @throws InvalidArgumentException  when the identifier is empty
     * @throws WrongEnvironmentException when the token does not belong to this environment
     * @throws AuthenticationException   on HTTP 401
     * @throws NotFoundException         on HTTP 404 (unknown check or owned by another client)
     * @throws ValidationException       on HTTP 422
     * @throws RateLimitException        on HTTP 429
     * @throws UnavailableException      on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable check
     */
    public function getCheck(string $id): Check
    {
        if ($id === '') {
            throw new InvalidArgumentException('The check identifier must not be empty.');
        }

        $result = $this->apiRequester->request('GET', '/api/v1/checks/' . rawurlencode($id));

        return Check::fromArray($result->data);
    }

    /**
     * Returns the state of the verification sources.
     *
     * @throws WrongEnvironmentException   when the token does not belong to this environment
     * @throws AuthenticationException     on HTTP 401
     * @throws RateLimitException          on HTTP 429
     * @throws UnavailableException        on HTTP 5xx or when the API cannot be reached
     * @throws UnexpectedResponseException when the response is not a readable status
     */
    public function status(): Status
    {
        $result = $this->apiRequester->request('GET', '/api/v1/status');

        return Status::fromList($result->data, $result->environment);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'environment' => $this->environment,
            'token' => self::maskToken($this->token),
            'apiRequester' => $this->apiRequester,
        ];
    }

    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $normalized = rtrim($baseUrl, '/');
        $parts = parse_url($normalized);

        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || !in_array($parts['scheme'], ['http', 'https'], true)
            || $parts['host'] === ''
            || array_key_exists('query', $parts)
            || array_key_exists('fragment', $parts)
        ) {
            throw new InvalidArgumentException('The base URL must be an absolute http(s) URL without query string or fragment.');
        }

        return $normalized;
    }

    private static function maskToken(string $token): string
    {
        $prefix = preg_replace('/^\d+\|/', '', $token) ?? $token;

        return str_starts_with($prefix, 'live_') ? 'live_****' : 'test_****';
    }
}
