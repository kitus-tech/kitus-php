<?php

declare(strict_types=1);

namespace Kitus\Tests\Http;

use Kitus\ErrorCode;
use Kitus\Exception\ApiException;
use Kitus\Exception\AuthenticationException;
use Kitus\Exception\NotFoundException;
use Kitus\Exception\RateLimitException;
use Kitus\Exception\UnavailableException;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Exception\ValidationException;
use Kitus\Exception\WrongEnvironmentException;
use Kitus\Http\ApiRequester;
use Kitus\Http\TransportRequest;
use Kitus\Http\TransportResponse;
use Kitus\KitusClient;
use Kitus\Testing\FakeTransport;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiRequesterTest extends TestCase
{
    private const BASE_URL = 'https://api.kitus.tech';
    private const TOKEN = '12|live_aaaaaaaaaa' . 'aaaaaaaaaa' . 'aaaaaaaaaa' . 'aaaaaaaaaa';

    private FakeTransport $transport;

    private ApiRequester $requester;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->requester = new ApiRequester(self::BASE_URL, self::TOKEN, $this->transport);
    }

    public function testSendsTheExpectedRequestWithoutBody(): void
    {
        $this->transport->pushJson(200, ['data' => ['id' => 'c_1']]);

        $result = $this->requester->request('GET', '/checks/c_1');

        self::assertSame(200, $result->status);
        self::assertSame(['id' => 'c_1'], $result->data);

        $request = $this->transport->lastRequest();
        self::assertInstanceOf(TransportRequest::class, $request);

        self::assertSame('GET', $request->method);
        self::assertSame(self::BASE_URL . '/checks/c_1', $request->url);
        self::assertNull($request->body);
        self::assertSame(
            [
                'Authorization' => 'Bearer ' . self::TOKEN,
                'Accept' => 'application/json',
                'User-Agent' => 'kitus-php/' . KitusClient::VERSION . ' PHP/' . PHP_VERSION,
            ],
            $request->headers,
        );
    }

    public function testSendsTheExpectedRequestWithBody(): void
    {
        $this->transport->pushJson(202, ['data' => ['id' => 'c_1', 'status' => 'pending']]);

        $body = ['vat_number' => 'FR 123 456 789', 'country' => 'fr'];

        $this->requester->request('POST', '/vat/checks', $body);

        $request = $this->transport->lastRequest();
        self::assertInstanceOf(TransportRequest::class, $request);

        self::assertSame('POST', $request->method);
        self::assertSame(self::BASE_URL . '/vat/checks', $request->url);
        self::assertSame(
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $request->body,
        );
        self::assertSame('application/json', $request->headers['Content-Type']);
    }

    public function testThePathMustStartWithASlash(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The API path must start with "/", got "checks/c_1".');

        $this->requester->request('GET', 'checks/c_1');
    }

    /**
     * @return array<string, array{int, array<string, mixed>}>
     */
    public static function successProvider(): array
    {
        return [
            '200 final check' => [200, ['id' => 'c_1', 'status' => 'final']],
            '202 pending check' => [202, ['id' => 'c_1', 'status' => 'pending']],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('successProvider')]
    public function testASuccessfulResponseReturnsTheStatusAndTheData(int $status, array $data): void
    {
        $this->transport->pushJson($status, ['data' => $data]);

        $result = $this->requester->request('GET', '/checks/c_1');

        self::assertSame($status, $result->status);
        self::assertSame($data, $result->data);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function malformedSuccessProvider(): array
    {
        return [
            'no data key' => [200, '{"id":"c_1"}'],
            'top level is a list' => [200, '[{"data":{}}]'],
            'top level is a scalar' => [200, '"final"'],
            'data is not an array' => [200, '{"data":"final"}'],
            'data is null' => [200, '{"data":null}'],
            'body is not JSON' => [200, '<html>ok</html>'],
            'empty body' => [202, ''],
        ];
    }

    #[DataProvider('malformedSuccessProvider')]
    public function testASuccessfulResponseWithoutADataArrayIsUnexpected(int $status, string $body): void
    {
        $this->transport->push(new TransportResponse($status, [], $body));

        try {
            $this->requester->request('GET', '/checks/c_1');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame($status, $e->getHttpStatus());
        }
    }

    public function testASuccessfulResponseWithANonStringEnvironmentIsUnexpected(): void
    {
        $this->transport->pushJson(200, ['environment' => ['live'], 'data' => ['id' => 'c_1']]);

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame(200, $e->getHttpStatus());
        }
    }

    public function testASuccessfulResponseCarriesTheTopLevelEnvironment(): void
    {
        $this->transport->pushJson(200, ['environment' => 'sandbox', 'data' => ['id' => 'c_1']]);

        $result = $this->requester->request('GET', '/status');

        self::assertSame('sandbox', $result->environment);
        self::assertSame(['id' => 'c_1'], $result->data);
    }

    /**
     * Builds a strict error envelope the API always returns.
     *
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    private static function envelope(string $code, string $message, array $details = []): array
    {
        return [
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ];
    }

    /**
     * @return array<string, array{int, array<string, mixed>, class-string<ApiException>, ?int, array<string, list<string>>}>
     */
    public static function errorResponseProvider(): array
    {
        return [
            'http 401' => [401, self::envelope('UNAUTHENTICATED', 'Unauthenticated.'), AuthenticationException::class, null, []],
            'http 404' => [404, self::envelope('NOT_FOUND', 'The resource was not found.'), NotFoundException::class, null, []],
            'http 422' => [422, self::envelope('VALIDATION_FAILED', 'The given data was invalid.'), ValidationException::class, null, []],
            'http 429 with a numeric retry-after' => [429, self::envelope('RATE_LIMITED', 'Too many requests.'), RateLimitException::class, 30, ['Retry-After' => ['30']]],
            'http 429 with a date retry-after' => [429, self::envelope('RATE_LIMITED', 'Too many requests.'), RateLimitException::class, null, ['Retry-After' => ['Wed, 21 Oct 2026 07:28:00 GMT']]],
            'http 429 without retry-after' => [429, self::envelope('RATE_LIMITED', 'Too many requests.'), RateLimitException::class, null, []],
            'http 500' => [500, self::envelope('INTERNAL_ERROR', 'An internal error occurred.'), UnavailableException::class, null, []],
            'http 503' => [503, self::envelope('INTERNAL_ERROR', 'An internal error occurred.'), UnavailableException::class, null, []],
            'http 418 any other 4xx' => [418, self::envelope('FUTURE_CODE', 'I am a teapot.'), ApiException::class, null, []],
        ];
    }

    /**
     * @param class-string<ApiException> $expectedClass
     * @param array<string, mixed> $body
     * @param array<string, list<string>> $headers
     */
    #[DataProvider('errorResponseProvider')]
    public function testAnErrorResponseIsConvertedToTheMatchingException(
        int $status,
        array $body,
        string $expectedClass,
        ?int $expectedRetryAfter,
        array $headers,
    ): void {
        $this->transport->pushJson($status, $body, $headers);

        try {
            $this->requester->request('GET', '/checks/c_1');
            self::fail(sprintf('An exception was expected for HTTP %d.', $status));
        } catch (ApiException $e) {
            self::assertSame($expectedClass, $e::class);
            self::assertSame($status, $e->getHttpStatus());
            self::assertStringStartsWith(sprintf('Kitus API error (HTTP %d)', $status), $e->getMessage());
            if ($e instanceof RateLimitException) {
                self::assertSame($expectedRetryAfter, $e->getRetryAfter());
            }
        }
    }

    public function testTheWrongEnvironmentCodeWinsOverAnyHttpStatus(): void
    {
        $body = ['error' => ['code' => 'WRONG_ENVIRONMENT', 'message' => 'This token is a live token, the sandbox was expected.', 'details' => []]];

        $this->transport->pushJson(401, $body);
        $this->transport->pushJson(403, $body);

        try {
            $this->requester->request('GET', '/checks/c_1');
            self::fail('A WrongEnvironmentException was expected.');
        } catch (WrongEnvironmentException $e) {
            self::assertSame(401, $e->getHttpStatus());
            self::assertSame('WRONG_ENVIRONMENT', $e->getErrorCode());
            self::assertStringContainsString('This token is a live token, the sandbox was expected.', $e->getMessage());
        }

        try {
            $this->requester->request('GET', '/checks/c_1');
            self::fail('A WrongEnvironmentException was expected.');
        } catch (WrongEnvironmentException $e) {
            self::assertSame(403, $e->getHttpStatus());
        }
    }

    public function testTheErrorCodeAndTheDetailsAreReadFromTheErrorEnvelope(): void
    {
        $body = self::envelope('INVALID_REQUESTER_INFO', 'The requester information was rejected.', [
            'reason' => 'unknown',
        ]);

        $this->transport->pushJson(422, $body);

        try {
            $this->requester->request('POST', '/vat/checks', ['vat' => 'XX']);
            self::fail('A ValidationException was expected.');
        } catch (ValidationException $e) {
            self::assertSame('INVALID_REQUESTER_INFO', $e->getErrorCode());
            self::assertSame(['reason' => 'unknown'], $e->getDetails());
            self::assertStringContainsString('The requester information was rejected.', $e->getMessage());
        }
    }

    public function testTheValidationDetailsFieldsAreReadAsStructuredDetails(): void
    {
        $body = self::envelope('VALIDATION_FAILED', 'The given data was invalid.', [
            'fields' => ['vat' => ['The vat field is required.'], 'max_age_days' => ['The max_age_days field must be between 1 and 365.']],
        ]);

        $this->transport->pushJson(422, $body);

        try {
            $this->requester->request('POST', '/vat/check', ['vat' => '']);
            self::fail('A ValidationException was expected.');
        } catch (ValidationException $e) {
            self::assertSame('VALIDATION_FAILED', $e->getErrorCode());
            self::assertSame(
                [
                    'fields' => [
                        'vat' => ['The vat field is required.'],
                        'max_age_days' => ['The max_age_days field must be between 1 and 365.'],
                    ],
                ],
                $e->getDetails(),
            );
        }
    }

    public function testAnUnknownErrorCodeIsStillReadAndKeptAsAString(): void
    {
        $this->transport->pushJson(500, self::envelope('FUTURE_CODE', 'An internal error occurred.'));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnavailableException was expected.');
        } catch (UnavailableException $e) {
            self::assertSame('FUTURE_CODE', $e->getErrorCode());
        }
    }

    /**
     * Every code of the contract enum maps to a correct exception.
     *
     * @return array<string, array{string, int, class-string<ApiException>}>
     */
    public static function codeProvider(): array
    {
        $checkCodes = [
            ErrorCode::FORMAT,
            ErrorCode::CIRCUIT_OPEN,
            ErrorCode::INVALID_INPUT,
            ErrorCode::MS_MAX_CONCURRENT_REQ,
            ErrorCode::MS_MAX_CONCURRENT_REQ_TIME,
            ErrorCode::GLOBAL_MAX_CONCURRENT_REQ,
            ErrorCode::GLOBAL_MAX_CONCURRENT_REQ_TIME,
            ErrorCode::MS_UNAVAILABLE,
            ErrorCode::SERVICE_UNAVAILABLE,
            ErrorCode::TIMEOUT,
            ErrorCode::IP_BLOCKED,
            ErrorCode::INVALID_REQUESTER_INFO,
            ErrorCode::VAT_BLOCKED,
            ErrorCode::INSEE_API_KEY_MISSING,
            ErrorCode::INSEE_QUOTA,
            ErrorCode::INSEE_SERVER_ERROR,
            ErrorCode::INSEE_HTTP_ERROR,
        ];

        $provider = [];

        foreach ($checkCodes as $code) {
            $provider[$code] = [$code, 500, UnavailableException::class];
        }

        $provider += [
            ErrorCode::UNAUTHENTICATED => [ErrorCode::UNAUTHENTICATED, 401, AuthenticationException::class],
            ErrorCode::WRONG_ENVIRONMENT => [ErrorCode::WRONG_ENVIRONMENT, 401, WrongEnvironmentException::class],
            ErrorCode::VALIDATION_FAILED => [ErrorCode::VALIDATION_FAILED, 422, ValidationException::class],
            ErrorCode::NOT_FOUND => [ErrorCode::NOT_FOUND, 404, NotFoundException::class],
            ErrorCode::NO_VALID_CHECK => [ErrorCode::NO_VALID_CHECK, 404, NotFoundException::class],
            ErrorCode::METHOD_NOT_ALLOWED => [ErrorCode::METHOD_NOT_ALLOWED, 405, ApiException::class],
            ErrorCode::RATE_LIMITED => [ErrorCode::RATE_LIMITED, 429, RateLimitException::class],
            ErrorCode::INTERNAL_ERROR => [ErrorCode::INTERNAL_ERROR, 500, UnavailableException::class],
            ErrorCode::REQUESTER_VAT_MISSING => [ErrorCode::REQUESTER_VAT_MISSING, 422, ValidationException::class],
        ];

        return $provider;
    }

    /**
     * @param class-string<ApiException> $expectedClass
     */
    #[DataProvider('codeProvider')]
    public function testEveryContractCodeIsReadAndMappedToAnException(string $code, int $status, string $expectedClass): void
    {
        $this->transport->pushJson($status, self::envelope($code, 'The request failed.'));

        try {
            $this->requester->request('GET', '/checks/c_1');
            self::fail(sprintf('An exception was expected for %s.', $code));
        } catch (ApiException $e) {
            self::assertSame($expectedClass, $e::class);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($status, $e->getHttpStatus());
        }
    }

    /**
     * 4xx responses are read strictly: a malformed error envelope is an
     * UnexpectedResponseException, never an UnavailableException.
     *
     * @return array<string, array{int, string}>
     */
    public static function malformedEnvelopeProvider(): array
    {
        return [
            'body is not JSON' => [404, '<html><body>Not Found</body></html>'],
            'empty body' => [404, ''],
            'top level is not an object' => [404, '[{"error":{"code":"NOT_FOUND","message":"x","details":{}}}]'],
            'error is not an object' => [404, '{"error":"nope"}'],
            'error is missing' => [404, '{"message":"nope"}'],
            'code is missing' => [404, '{"error":{"message":"nope","details":{}}}'],
            'code is not a string' => [404, '{"error":{"code":500,"message":"nope","details":{}}}'],
            'message is missing' => [404, '{"error":{"code":"NOT_FOUND","details":{}}}'],
            'message is not a string' => [404, '{"error":{"code":"NOT_FOUND","message":42,"details":{}}}'],
            'details is missing' => [404, '{"error":{"code":"NOT_FOUND","message":"nope"}}'],
            'details is not an object' => [404, '{"error":{"code":"NOT_FOUND","message":"nope","details":["a","b"]}}'],
            'details is a scalar' => [404, '{"error":{"code":"NOT_FOUND","message":"nope","details":"nope"}}'],
        ];
    }

    #[DataProvider('malformedEnvelopeProvider')]
    public function testAMalformedErrorEnvelopeIsUnexpected(int $status, string $body): void
    {
        $this->transport->push(new TransportResponse($status, [], $body));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame($status, $e->getHttpStatus());
            self::assertNull($e->getErrorCode());
        }
    }

    public function testALongApiMessageIsTruncatedToTwoHundredCharacters(): void
    {
        $this->transport->pushJson(500, self::envelope('INTERNAL_ERROR', str_repeat('a', 250)));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnavailableException was expected.');
        } catch (UnavailableException $e) {
            self::assertSame('Kitus API error (HTTP 500): ' . str_repeat('a', 200), $e->getMessage());
        }
    }

    public function testAValidErrorEnvelopeIsKeptForEvery5xxStatus(): void
    {
        $this->transport->pushJson(500, self::envelope(ErrorCode::INTERNAL_ERROR, 'An internal error occurred.'));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnavailableException was expected.');
        } catch (UnavailableException $e) {
            self::assertSame(500, $e->getHttpStatus());
            self::assertSame(ErrorCode::INTERNAL_ERROR, $e->getErrorCode());
            self::assertSame([], $e->getDetails());
        }
    }

    /**
     * A 5xx is always an UnavailableException, even when the body comes from a
     * proxy or is otherwise unreadable. No code, no details — the API did not
     * answer, so the SDK has nothing to read.
     *
     * @return array<string, array{int, string}>
     */
    public static function unreadable5xxProvider(): array
    {
        return [
            '502 HTML body' => [502, '<html><body><h1>Bad Gateway</h1></body></html>'],
            '503 empty body' => [503, ''],
            '504 JSON without error envelope' => [504, '{"message":"Gateway Timeout"}'],
        ];
    }

    #[DataProvider('unreadable5xxProvider')]
    public function testAnUnreadable5xxIsAnUnavailableException(int $status, string $body): void
    {
        $this->transport->push(new TransportResponse($status, [], $body));

        try {
            $this->requester->request('GET', '/status');
            self::fail(sprintf('An UnavailableException was expected for HTTP %d.', $status));
        } catch (UnavailableException $e) {
            self::assertSame($status, $e->getHttpStatus());
            self::assertNull($e->getErrorCode());
            self::assertSame([], $e->getDetails());
            self::assertSame(sprintf('Kitus API error (HTTP %d)', $status), $e->getMessage());
        }
    }

    public function testAValid5xxEnvelopeKeepsTheCodeAndDetails(): void
    {
        $body = self::envelope('INTERNAL_ERROR', 'An internal error occurred.', ['reason' => 'unknown']);

        $this->transport->pushJson(503, $body);

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnavailableException was expected.');
        } catch (UnavailableException $e) {
            self::assertSame(503, $e->getHttpStatus());
            self::assertSame('INTERNAL_ERROR', $e->getErrorCode());
            self::assertSame(['reason' => 'unknown'], $e->getDetails());
        }
    }

    public function testAMalformed404ResponseIsUnexpected(): void
    {
        $this->transport->push(new TransportResponse(404, [], '<html><body>Not Found</body></html>'));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame(404, $e->getHttpStatus());
        }
    }

    public function testAnEmpty401ResponseIsUnexpected(): void
    {
        $this->transport->push(new TransportResponse(401, [], ''));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnexpectedResponseException was expected.');
        } catch (UnexpectedResponseException $e) {
            self::assertSame(401, $e->getHttpStatus());
        }
    }

    public function testATruncatedApiMessageStaysValidUtf8(): void
    {
        // 100 repetitions of 3 accented characters (2 + 3 + 2 UTF-8 bytes) = 300 characters,
        // so a byte truncation at 200 would split the 3-byte character in the middle.
        $message = str_repeat('é' . "\u{1E47}" . 'é', 100);

        $this->transport->pushJson(500, self::envelope('INTERNAL_ERROR', $message));

        try {
            $this->requester->request('GET', '/status');
            self::fail('An UnavailableException was expected.');
        } catch (UnavailableException $e) {
            $prefix = 'Kitus API error (HTTP 500): ';
            self::assertStringStartsWith($prefix, $e->getMessage());
            $truncated = substr($e->getMessage(), strlen($prefix));

            self::assertNotSame($message, $truncated);
            self::assertSame(200, preg_match_all('/./us', $truncated));
            self::assertSame(1, preg_match('//u', $truncated));
            self::assertTrue(str_starts_with($message, $truncated));
        }
    }

    /**
     * @return array<string, array{int, array<string, mixed>|string}>
     */
    public static function tokenLeakProvider(): array
    {
        return [
            'http 401' => [401, self::envelope('UNAUTHENTICATED', 'Unauthenticated.')],
            'http 422 with a validation envelope' => [422, self::envelope('VALIDATION_FAILED', 'Invalid vat.', ['fields' => ['vat' => ['The vat field is required.']]])],
            'http 429' => [429, self::envelope('RATE_LIMITED', 'Too many requests.')],
            'http 503 with an empty body' => [503, '<html>not json</html>'], // the body is not JSON at all
        ];
    }

    /**
     * @param array<string, mixed>|string $body
     */
    #[DataProvider('tokenLeakProvider')]
    public function testTheTokenNeverAppearsInAnExceptionMessage(int $status, array|string $body): void
    {
        if (is_string($body)) {
            $this->transport->push(new TransportResponse($status, [], $body));
        } else {
            $this->transport->pushJson($status, $body);
        }

        try {
            $this->requester->request('POST', '/vat/checks', ['token' => self::TOKEN]);
            self::fail('An exception was expected.');
        } catch (ApiException $e) {
            self::assertStringNotContainsString(self::TOKEN, $e->getMessage());
        }
    }

    public function testDebugInfoMasksTheToken(): void
    {
        $info = $this->requester->__debugInfo();

        self::assertSame(self::BASE_URL, $info['baseUrl']);
        self::assertSame('live_****', $info['token']);
        self::assertStringNotContainsString(self::TOKEN, json_encode($info, JSON_THROW_ON_ERROR));
    }
}
