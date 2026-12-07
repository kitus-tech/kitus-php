<?php

declare(strict_types=1);

namespace Kitus\Tests;

use Kitus\Environment;
use Kitus\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    /**
     * @return array<string, array{string, Environment}>
     */
    public static function validTokenProvider(): array
    {
        return [
            'test token maps to the sandbox' => ['test_' . str_repeat('a', 40), Environment::Sandbox],
            'live token maps to production' => ['live_' . str_repeat('b', 40), Environment::Live],
            'Sanctum id prefix is tolerated' => ['12|live_' . str_repeat('c', 40), Environment::Live],
            'Sanctum id prefix with a test token' => ['42|test_' . str_repeat('d', 40), Environment::Sandbox],
        ];
    }

    #[DataProvider('validTokenProvider')]
    public function testFromTokenInfersTheEnvironment(string $token, Environment $expected): void
    {
        self::assertSame($expected, Environment::fromToken($token));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTokenProvider(): array
    {
        return [
            'empty string' => [''],
            'unknown prefix' => ['prod_' . str_repeat('a', 40)],
            'uppercase prefix' => ['TEST_' . str_repeat('a', 40)],
            'prefix only, no secret' => ['live_'],
            'token containing a space' => ['test_' . str_repeat('a', 20) . ' ' . str_repeat('b', 20)],
            'token containing a newline' => ['test_' . str_repeat('a', 20) . "\n" . str_repeat('b', 20)],
            'token containing a dash' => ['test_' . str_repeat('a', 20) . '-' . str_repeat('b', 20)],
            'token containing a dot' => ['test_' . str_repeat('a', 20) . '.' . str_repeat('b', 20)],
        ];
    }

    #[DataProvider('invalidTokenProvider')]
    public function testFromTokenRejectsInvalidTokens(string $token): void
    {
        $this->expectException(InvalidArgumentException::class);

        Environment::fromToken($token);
    }

    public function testRejectionMessageNeverContainsTheToken(): void
    {
        $marker = 'MARKER-UNIQUE-42';
        $token = 'test_' . $marker . str_repeat('a', 20);

        try {
            Environment::fromToken($token);
        } catch (InvalidArgumentException $exception) {
            self::assertSame('The API token must start with "live_" or "test_".', $exception->getMessage());
            self::assertStringNotContainsString($token, $exception->getMessage());
            self::assertStringNotContainsString($marker, $exception->getMessage());

            return;
        }

        $this->fail('The token was not rejected.');
    }
}
