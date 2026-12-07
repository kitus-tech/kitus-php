<?php

declare(strict_types=1);

namespace Kitus\Tests\Exception;

use Kitus\Exception\ApiException;
use Kitus\Exception\AuthenticationException;
use Kitus\Exception\KitusExceptionInterface;
use Kitus\Exception\NetworkException;
use Kitus\Exception\NotFoundException;
use Kitus\Exception\RateLimitException;
use Kitus\Exception\UnavailableException;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Exception\ValidationException;
use Kitus\Exception\WrongEnvironmentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ApiExceptionTest extends TestCase
{
    public function testGettersReturnTheConstructorArguments(): void
    {
        $previous = new RuntimeException('upstream');
        $exception = new ApiException('Kitus API error (HTTP 500)', 500, 'INTERNAL', ['key' => 'value'], $previous);

        self::assertSame('Kitus API error (HTTP 500)', $exception->getMessage());
        self::assertSame(0, $exception->getCode());
        self::assertSame(500, $exception->getHttpStatus());
        self::assertSame('INTERNAL', $exception->getErrorCode());
        self::assertSame(['key' => 'value'], $exception->getDetails());
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testOptionalArgumentsDefaultToNullAndEmptyArray(): void
    {
        $exception = new ApiException('message', null);

        self::assertNull($exception->getHttpStatus());
        self::assertNull($exception->getErrorCode());
        self::assertSame([], $exception->getDetails());
    }

    public function testApiExceptionExtendsRuntimeExceptionAndImplementsKitusExceptionInterface(): void
    {
        $exception = new ApiException('message', null);

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertInstanceOf(KitusExceptionInterface::class, $exception);
    }

    public function testEverySpecificExceptionIsAnApiException(): void
    {
        /** @var list<ApiException> $exceptions */
        $exceptions = [
            new AuthenticationException('m', 401),
            new WrongEnvironmentException('m', 403, 'WRONG_ENVIRONMENT'),
            new NotFoundException('m', 404),
            new ValidationException('m', 422),
            new RateLimitException('m', 429, null, [], null, 30),
            new UnavailableException('m', 500),
            new NetworkException('m'),
            new UnexpectedResponseException('m', 200),
        ];

        foreach ($exceptions as $exception) {
            self::assertInstanceOf(KitusExceptionInterface::class, $exception);
        }

        self::assertInstanceOf(UnavailableException::class, new NetworkException('m'));
    }

    public function testNetworkExceptionAlwaysHasANullHttpStatus(): void
    {
        $previous = new RuntimeException('upstream');
        $exception = new NetworkException('boom', 'SOME_CODE', ['a' => 1], $previous);

        self::assertInstanceOf(UnavailableException::class, $exception);
        self::assertSame('boom', $exception->getMessage());
        self::assertNull($exception->getHttpStatus());
        self::assertSame('SOME_CODE', $exception->getErrorCode());
        self::assertSame(['a' => 1], $exception->getDetails());
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testRateLimitExceptionExposesRetryAfter(): void
    {
        self::assertSame(30, (new RateLimitException('m', 429, null, [], null, 30))->getRetryAfter());
        self::assertNull((new RateLimitException('m', 429))->getRetryAfter());
    }
}
