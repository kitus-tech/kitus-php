<?php

declare(strict_types=1);

namespace Kitus\Tests\Http;

use Kitus\Http\TransportResponse;
use PHPUnit\Framework\TestCase;

final class TransportResponseTest extends TestCase
{
    public function testHeaderKeysAreNormalizedToLowercase(): void
    {
        $response = new TransportResponse(
            200,
            [
                'Content-Type' => ['application/json'],
                'X-Request-Id' => ['abc'],
            ],
            'body',
        );

        self::assertSame(
            [
                'content-type' => ['application/json'],
                'x-request-id' => ['abc'],
            ],
            $response->headers,
        );
    }

    public function testHeaderIsCaseInsensitiveAndReturnsTheFirstValue(): void
    {
        $response = new TransportResponse(200, ['X-Custom' => ['a', 'b']], '');

        self::assertSame('a', $response->header('x-custom'));
        self::assertSame('a', $response->header('X-CUSTOM'));
        self::assertSame('a', $response->header('x-CuStOm'));
        self::assertNull($response->header('missing'));
    }

    public function testHeaderReturnsNullForAnEmptyValueList(): void
    {
        $response = new TransportResponse(200, ['X-Empty' => []], '');

        self::assertNull($response->header('x-empty'));
    }
}
