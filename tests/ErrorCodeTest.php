<?php

declare(strict_types=1);

namespace Kitus\Tests;

use Kitus\ErrorCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The constants must match the enum of the contract (docs/openapi.yaml), which
 * is the source of truth. The list is written out here on purpose: if a code
 * is added or renamed, this test must be updated by hand.
 */
final class ErrorCodeTest extends TestCase
{
    /**
     * @return array<string, list<string>>
     */
    public static function contractCodes(): array
    {
        return [
            'FORMAT' => ['FORMAT'],
            'CIRCUIT_OPEN' => ['CIRCUIT_OPEN'],
            'INVALID_INPUT' => ['INVALID_INPUT'],
            'MS_MAX_CONCURRENT_REQ' => ['MS_MAX_CONCURRENT_REQ'],
            'MS_MAX_CONCURRENT_REQ_TIME' => ['MS_MAX_CONCURRENT_REQ_TIME'],
            'GLOBAL_MAX_CONCURRENT_REQ' => ['GLOBAL_MAX_CONCURRENT_REQ'],
            'GLOBAL_MAX_CONCURRENT_REQ_TIME' => ['GLOBAL_MAX_CONCURRENT_REQ_TIME'],
            'MS_UNAVAILABLE' => ['MS_UNAVAILABLE'],
            'SERVICE_UNAVAILABLE' => ['SERVICE_UNAVAILABLE'],
            'TIMEOUT' => ['TIMEOUT'],
            'IP_BLOCKED' => ['IP_BLOCKED'],
            'INVALID_REQUESTER_INFO' => ['INVALID_REQUESTER_INFO'],
            'VAT_BLOCKED' => ['VAT_BLOCKED'],
            'INSEE_API_KEY_MISSING' => ['INSEE_API_KEY_MISSING'],
            'INSEE_QUOTA' => ['INSEE_QUOTA'],
            'INSEE_SERVER_ERROR' => ['INSEE_SERVER_ERROR'],
            'INSEE_HTTP_ERROR' => ['INSEE_HTTP_ERROR'],
            'UNAUTHENTICATED' => ['UNAUTHENTICATED'],
            'WRONG_ENVIRONMENT' => ['WRONG_ENVIRONMENT'],
            'VALIDATION_FAILED' => ['VALIDATION_FAILED'],
            'NOT_FOUND' => ['NOT_FOUND'],
            'METHOD_NOT_ALLOWED' => ['METHOD_NOT_ALLOWED'],
            'NO_VALID_CHECK' => ['NO_VALID_CHECK'],
            'RATE_LIMITED' => ['RATE_LIMITED'],
            'INTERNAL_ERROR' => ['INTERNAL_ERROR'],
            'REQUESTER_VAT_MISSING' => ['REQUESTER_VAT_MISSING'],
        ];
    }

    #[DataProvider('contractCodes')]
    public function testEveryConstantExistsAndHasTheContractValue(string $code): void
    {
        $reflection = new ReflectionClass(ErrorCode::class);

        self::assertArrayHasKey($code, $reflection->getConstants());
        self::assertSame($code, $reflection->getConstant($code));
    }

    public function testTheListMatchesTheContractEnumExactly(): void
    {
        $reflection = new ReflectionClass(ErrorCode::class);

        self::assertSame(
            array_keys(self::contractCodes()),
            array_keys($reflection->getConstants()),
        );
    }
}
