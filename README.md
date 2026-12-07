# kitus-php

[![Latest Version](https://img.shields.io/packagist/v/kitus/kitus-php.svg)](https://packagist.org/packages/kitus/kitus-php)
[![PHP Version](https://img.shields.io/packagist/php-v/kitus/kitus-php.svg?label=php)](https://packagist.org/packages/kitus/kitus-php)
[![License](https://img.shields.io/packagist/l/kitus/kitus-php.svg)](https://packagist.org/packages/kitus/kitus-php)

PHP SDK for the Kitus API. Today it verifies VAT numbers (VIES) and French companies (Sirene). E-invoicing and e-reporting are on the way.

> **Pre-release: the API may still change before 1.0.**

> The Kitus API is in **private beta**. See [https://kitus.tech](https://kitus.tech) for details and for access.

## Requirements

- PHP 8.1 or later.
- A [PSR-18](https://www.php-fig.org/psr/psr-18/) HTTP client and [PSR-17](https://www.php-fig.org/psr/psr-17/) factories. When none is injected, they are discovered automatically with [php-http/discovery](https://github.com/php-http/Discovery) as soon as one is installed, for example:

    ```bash
    composer require symfony/http-client nyholm/psr7
    ```

    (or `composer require guzzlehttp/guzzle` for Guzzle 7.)

## Installation

```bash
composer require kitus/kitus-php
```

The SDK does not bundle an HTTP client: you must supply one (Symfony HttpClient, Guzzle, Laminas, etc.) — see [Custom HTTP client](#custom-http-client) below or let php-http/discovery find one when it is installed.

## API keys

The API is in **private beta**. Keys are issued on request at [https://kitus.tech](https://kitus.tech):

- **Sandbox keys** (`test_…`) target the sandbox: no call reaches a real service, and the reserved sandbox numbers (see [Reserved sandbox numbers](#reserved-sandbox-numbers)) always return a deterministic result.
- **Live keys** (`live_…`) target production and perform real verifications.

The environment is inferred from the token prefix (`test_…` → sandbox, `live_…` → live) — it is never chosen separately, and a `test_…` token cannot be used against a live base URL (and conversely): the API rejects the call.

## Getting started

The base URL and the token are both required; there is no default.

```php
use Kitus\KitusClient;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

$kitus->environment(); // Environment::Sandbox or Environment::Live
```

The environment is inferred from the token prefix: a `test_…` token targets the **sandbox** (no call reaches a real service), a `live_…` token targets **live** production. The token itself is never exposed: `var_dump()` and `print_r()` only show a masked value such as `test_****`.

## Verifying a VAT number

`vat()` verifies a number and returns a `Check`. Read `status` (a `VatStatus`) and `final`: `final` is true when the result is settled and will not change.

```php
use Kitus\KitusClient;
use Kitus\Response\VatStatus;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

$check = $kitus->vat('FR12345678901');

// `final` is true when the result is settled and will not change.
if ($check->final) {
    match ($check->status) {
        VatStatus::Valid   => $decision = 'valid',
        VatStatus::Invalid => $decision = 'invalid',
        // `unavailable`: the service could not be reached — see the golden rule.
        default            => $decision = 'unavailable',
    };
}
// When final is false the result is still pending: the definitive answer
// arrives through a webhook or through getCheck() (poll the check by id).
```

> **Golden rule** — `unavailable` means the verification service could not be reached. It is **never** "the number is invalid", and it is **never** an exception. It is a normal answer, returned as a `Check`.

When `final` is `false`, the definitive result arrives through a webhook (see below) or by polling:

```php
use Kitus\KitusClient;

$check = $kitus->vat('FR12345678901');

if (!$check->final) {
    // Poll the check by its id until it becomes final.
    $check = $kitus->getCheck($check->id);
}
```

As a fallback at payment time, `lastValidVat()` returns the last `valid` check within the window, or `null` when there is none (the number was never checked, or the window expired):

```php
use Kitus\KitusClient;

// Optional window in days (1 to 365, default 30 on the server).
$last = $kitus->lastValidVat('FR12345678901');

if ($last === null) {
    // No valid check in the window: refuse or flag the invoice.
} else {
    // $last->status is VatStatus::Valid, $last->final is the settled state.
}
```

### Proof of verification

The consultation number returned by VIES is the **proof** of a verification in the company's name (self-liquidation). A verdict can come from the cache shared between companies of the same environment, but the proof is specific to each company: with `proof: true`, the API only accepts a cached answer obtained with this company's own VAT number — otherwise it makes a real call to VIES, which can mean a `pending` answer where a verdict-only read would have been instant.

```php
use Kitus\KitusClient;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

// At invoicing time: require the proof owned by the company.
$check = $kitus->vat('FR12345678901', proof: true);

if ($check->hasProof()) {
    // $check->consultationNumber is the proof of self-liquidation.
}
```

`hasProof()` returns `true` when the check carries a proof (`data.proof` is `true`), falling back to the presence of a consultation number when `data.proof` is absent. A `lastValidVat(..., proof: true)` that finds no proof for the company in the window still returns `null`.

## Checking a French company

`company()` verifies a company identifier — a SIREN (9 digits) or a SIRET (14 digits) for France.

```php
use Kitus\KitusClient;
use Kitus\Response\CompanyStatus;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

// A SIRET (14 digits); a SIREN (9 digits) is also accepted.
$check = $kitus->company('FR', '35600000000019');

// `final` is true when the result is settled and will not change.
if ($check->final) {
    match ($check->status) {
        CompanyStatus::Active    => $decision = 'active',
        CompanyStatus::Ceased    => $decision = 'ceased',
        CompanyStatus::Partial   => $decision = 'partial',   // INSEE partial disclosure — see below
        CompanyStatus::NotFound  => $decision = 'not_found', // the identifier does not exist
        default                   => $decision = 'other',    // unavailable / not_supported
    };
}
```

> **`partial` — legal constraint.** A `partial` status means the company is only partially disclosed by INSEE. Those data may **only** be used to prefill the invoicing of the client's own invoices. They must **never** be redistributed, stored for prospecting, or used to contact the company.

## Combined check

`check()` runs the VAT and the company verification together and adds consistency notes.

```php
use Kitus\KitusClient;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

$combined = $kitus->check('FR12345678901', 'FR', '12345678900012');

$combined->vat->status;          // VatStatus
$combined->company->status;      // CompanyStatus
$combined->consistency->sirenMatch; // SirenMatch: whether the SIREN of the VAT
                                    // number matches the provided SIREN/SIRET
$combined->consistency->nameMatch;  // NameMatch: how well the two names match
```

The consistency notes (`siren_match`, `name_match`) are **indicative only**: they never block the result of either check.

## Source status

`status()` returns the state of the verification sources (e.g. whether a source is up, and the state of its circuit breaker).

```php
use Kitus\KitusClient;

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'));

$status = $kitus->status();

foreach ($status->sources as $source) {
    // $source->source, $source->country,
    // $source->lastSuccessAt, $source->lastFailureAt,
    // $source->circuit?->state, $source->circuit?->secondsUntilReopen
}
```

## Webhooks

Kitus delivers a `check.finalized` webhook when a check becomes final. Verify the delivery with `WebhookVerifier` and read the raw body exactly as received.

```php
<?php

declare(strict_types=1);

use Kitus\Exception\SignatureVerificationException;
use Kitus\Webhook\WebhookEvent;
use Kitus\Webhook\WebhookVerifier;

require 'vendor/autoload.php';

// The secret is the webhook secret of your Kitus client.
$verifier = new WebhookVerifier((string) getenv('KITUS_WEBHOOK_SECRET'));

// The payload must be the RAW request body, exactly as received — never a
// re-encoded or pretty-printed version: the signature is computed over the raw
// bytes.
try {
    $event = $verifier->verifyFromHeaders(
        file_get_contents('php://input'),
        getallheaders(),
    );
} catch (SignatureVerificationException) {
    http_response_code(400); // rejected: bad signature, bad timestamp, ...
    exit;
}

// Deduplicate on the event id: it is stable between the retries of the same
// delivery. Persist it (a unique column) and skip when it was already seen.

// Acknowledge quickly with a 2xx, then process the event later (queue, cron,
// ...). Unknown event types are ignored on purpose: more types will be added.
//
//   if ($event->type === WebhookEvent::CHECK_FINALIZED) {
//       $check = $event->check(); // the Check carried by the event
//   }

http_response_code(200);
```

A `SignatureVerificationException` covers a missing header, an invalid or out-of-window timestamp, and a signature that does not match.

## Testing your integration

### `FakeTransport`

`FakeTransport` (part of the public API) scripts the HTTP responses of a `KitusClient` for application tests: no network is involved.

```php
use Kitus\KitusClient;
use Kitus\Response\VatStatus;
use Kitus\Testing\FakeTransport;
use PHPUnit\Framework\TestCase;

final class VatTest extends TestCase
{
    public function testItVerifiesAValidVatNumber(): void
    {
        $transport = new FakeTransport();
        $transport->pushJson(200, [
            'data' => [
                'id' => 'chk_01j2n3p4q5r6s7t8v9w0x1y2z3',
                'type' => 'vat',
                'status' => 'valid',
                'number' => 'FR12345678901',
                'cached' => false,
                'final' => true,
                'attempts' => 1,
            ],
        ]);

        $kitus = new KitusClient('https://api.kitus.tech', 'test_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $transport);

        $check = $kitus->vat('FR12345678901');

        self::assertSame(VatStatus::Valid, $check->status);
        self::assertTrue($check->final);

        $request = $transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->method);
        self::assertSame('https://api.kitus.tech/api/v1/vat/check', $request->url);
        self::assertSame('{"vat":"FR12345678901"}', $request->body);
    }
}
```

Responses are returned in the order they were queued, and every request is recorded (`requests()`, `lastRequest()`). `pushNetworkError()` queues a network failure.

### Reserved sandbox numbers

In the sandbox, the last digit of a number selects the result, so every branch is reachable without a real service.

VAT numbers (France):

| Number | Result |
|---|---|
| ending in `01` (e.g. `FR00000000001`) | `valid` |
| ending in `02` | `invalid` |
| ending in `03` | `unavailable` (`error_code` `MS_MAX_CONCURRENT_REQ`), not final: Kitus retries during the retry window (24 hours by default), then the check finalizes as `unavailable` |
| ending in `04` | same behavior as `…03`, with `error_code` `TIMEOUT` (simulated source timeout) |
| ending in `05` | `unavailable` on the first two attempts, then `valid`: the final result arrives after the first retries (webhook or `getCheck()`) |

Company identifiers (France, SIREN):

| SIREN | Result |
|---|---|
| `000000001` | `active` |
| `000000002` | `ceased` |
| `000000003` | `partial` |
| `000000004` | `not_found` |
| `000000005` | `unavailable`, not final: same behavior as `…03` (retries during the window, then final `unavailable`) |

Use `…03` and `…04` to test displaying an unavailable result and your fallback (`lastValidVat()`), and `…05` to test receiving the final result through a webhook.

## Error handling

Every error raised by the SDK implements `KitusExceptionInterface`; catch that interface to catch them all.

```
InvalidArgumentException            (extends \InvalidArgumentException) — bad client configuration
ApiException                          (extends \RuntimeException) — httpStatus ?int, errorCode ?string, details array
├── AuthenticationException           401
├── WrongEnvironmentException         code WRONG_ENVIRONMENT (takes precedence over the HTTP status)
├── NotFoundException                  404
├── ValidationException                422
├── RateLimitException                 429 — retryAfter ?int (Retry-After header, in seconds)
├── UnavailableException               5xx
│   └── NetworkException               PSR-18 error, httpStatus null
└── UnexpectedResponseException        unreadable JSON, malformed error envelope, missing field, unknown check status
SignatureVerificationException        (extends \RuntimeException) — rejected webhook
```

Any other 4xx (including 405) is returned as a plain `ApiException`.

Every non-2xx response from the API carries the same envelope:

```json
{
  "error": {
    "code": "WRONG_ENVIRONMENT",
    "message": "This token is a live token, the sandbox was expected.",
    "details": {}
  }
}
```

The SDK reads this envelope strictly: an error response that does not carry a valid one raises an `UnexpectedResponseException` — with one exception: a 5xx is always an `UnavailableException`, even when the body comes from a proxy (HTML, empty or not an envelope at all), with the envelope's code and details when it is readable and with no code otherwise. The `message` is translated by the API according to the `Accept-Language` header (`fr` or `en`, default `en`). The SDK never relies on it — only the HTTP status and the `code` are used.

`details` is always an object:

- `{}` when empty
- `{"fields": {"vat": ["The vat field is required."]}}` for a `VALIDATION_FAILED` error (422): one list of messages per field

### Error codes

The SDK exposes the codes as string constants, `Kitus\ErrorCode`. Codes are **not** an enum and the list is open: the API may add codes, so the SDK keeps the code as a plain string in `getErrorCode()` and never rejects an unknown one.

```php
use Kitus\ErrorCode;

$e->getErrorCode();          // e.g. 'WRONG_ENVIRONMENT' — a plain string
$e->getErrorCode() === ErrorCode::WRONG_ENVIRONMENT;
```

| Code | HTTP | Meaning |
|---|---|---|
| `UNAUTHENTICATED` | 401 | Missing, invalid or unattached token |
| `WRONG_ENVIRONMENT` | 401 | Token prefix does not match the client environment (takes precedence over the HTTP status) |
| `VALIDATION_FAILED` | 422 | Unusable request (missing/mistyped field, forbidden value) — `details.fields` carries the messages per field |
| `NOT_FOUND` | 404 | Unknown route or missing resource |
| `NO_VALID_CHECK` | 404 | No valid check in the window (or proof requested without a resolved requester number) |
| `METHOD_NOT_ALLOWED` | 405 | Known route, disallowed method |
| `REQUESTER_VAT_MISSING` | 422 | Proof requested without a resolved requester number — no check is created |
| `RATE_LIMITED` | 429 | Client quota exceeded |
| `INTERNAL_ERROR` | 500 | Internal error — no trace or internal detail, even with `APP_DEBUG=true` |

The check codes (`FORMAT`, `CIRCUIT_OPEN`, `INVALID_INPUT`, `MS_MAX_CONCURRENT_REQ`, `MS_MAX_CONCURRENT_REQ_TIME`, `GLOBAL_MAX_CONCURRENT_REQ`, `GLOBAL_MAX_CONCURRENT_REQ_TIME`, `MS_UNAVAILABLE`, `SERVICE_UNAVAILABLE`, `TIMEOUT`, `IP_BLOCKED`, `INVALID_REQUESTER_INFO`, `VAT_BLOCKED`, `INSEE_API_KEY_MISSING`, `INSEE_QUOTA`, `INSEE_SERVER_ERROR`, `INSEE_HTTP_ERROR`) appear in a check's `error_code` field. `INSEE_HTTP_ERROR` (Sirene/INSEE: unexpected 4xx) replaces the former `INSEE_HTTP_<status>` codes; the HTTP status is in the check's `data.http_status`.

```php
use Kitus\Exception\ApiException;
use Kitus\Exception\KitusExceptionInterface;
use Kitus\Exception\NetworkException;
use Kitus\Exception\RateLimitException;
use Kitus\Exception\UnavailableException;

try {
    $check = $kitus->vat('FR12345678901');
} catch (RateLimitException $e) {
    $wait = $e->getRetryAfter() ?? 60; // seconds from the Retry-After header
    // wait, then retry
} catch (NetworkException|UnavailableException) {
    // The API could not be reached or is temporarily down: retry later.
} catch (ApiException $e) {
    // A structured 4xx/5xx error.
    $status = $e->getHttpStatus(); // e.g. 401, 404, 422, 429, 503
    $code = $e->getErrorCode();    // e.g. ErrorCode::WRONG_ENVIRONMENT
    // Never rely on $e->getMessage(): it is generated in English and may change.
} catch (KitusExceptionInterface) {
    // A bad configuration (InvalidArgumentException) or a rejected webhook.
}
```

`NetworkException` and `UnavailableException` mean "try again later". The `Accept-Language` header is not sent by the SDK, so the API answers in English by default; the message is still never used for logic.

## Custom HTTP client

When you need a specific client (timeouts, proxies, retry policies), build a `Psr18Transport` with an explicit PSR-18 client and PSR-17 factories, then pass it to the client:

```php
use GuzzleHttp\Client;
use Kitus\Http\Psr18Transport;
use Kitus\KitusClient;
use Nyholm\Psr7\Factory\Psr17Factory;

$psr17 = new Psr17Factory();

$transport = new Psr18Transport(
    client: new Client(),
    requestFactory: $psr17,
    streamFactory: $psr17,
);

$kitus = new KitusClient('https://api.kitus.tech', (string) getenv('KITUS_TOKEN'), $transport);
```

When bundling the SDK prefixed (php-scoper) into a WordPress or PrestaShop module, pass the client and factories explicitly rather than relying on discovery: a prefixed namespace is not found by php-http/discovery.

## Versioning

`kitus-php` follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html). While the version is `0.x`, a minor release (`0.(x+1).0`) may contain incompatible changes.

## Development

```bash
composer install
composer test        # PHPUnit
composer stan        # PHPStan, level 8
composer cs          # style check (php-cs-fixer)
composer cs:fix      # style fix
composer check       # cs + stan + test
composer test:php81  # run the tests in a PHP 8.1 container (Podman)
```

Continuous integration runs on GitLab (`.gitlab-ci.yml`): style and PHPStan once on PHP 8.5, and the test suite on PHP 8.1 to 8.5 on every push.

## Links

- [kitus.tech](https://kitus.tech) — the Kitus API: documentation, access to keys, support.
- [GitHub repository](https://github.com/kitus-tech/kitus-php) — source code and issues.

## License

MIT — see [LICENSE](LICENSE).
