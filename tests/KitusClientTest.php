<?php

declare(strict_types=1);

namespace Kitus\Tests;

use Kitus\Environment;
use Kitus\Exception\InvalidArgumentException;
use Kitus\KitusClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KitusClientTest extends TestCase
{
    private const BASE_URL = 'https://api.kitus.tech';
    private const TEST_TOKEN = 'test_aaaaaaaaaa' . 'aaaaaaaaaa' . 'aaaaaaaaaa' . 'aaaaaaaaaa';

    /**
     * @return array<string, array{string, string}>
     */
    public static function validBaseUrlProvider(): array
    {
        return [
            'plain host' => [self::BASE_URL, self::BASE_URL],
            'trailing slash is removed' => [self::BASE_URL . '/', self::BASE_URL],
            'base path is kept' => [self::BASE_URL . '/proxy', self::BASE_URL . '/proxy'],
            'base path with trailing slash' => [self::BASE_URL . '/proxy/', self::BASE_URL . '/proxy'],
            'http scheme is accepted' => ['http://127.0.0.1:8080/api', 'http://127.0.0.1:8080/api'],
        ];
    }

    #[DataProvider('validBaseUrlProvider')]
    public function testConstructorAcceptsValidBaseUrls(string $url, string $expected): void
    {
        $client = new KitusClient($url, self::TEST_TOKEN);

        self::assertSame($expected, $client->baseUrl());
        self::assertSame(Environment::Sandbox, $client->environment());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBaseUrlProvider(): array
    {
        return [
            'empty string' => [''],
            'host without scheme' => ['api.kitus.tech'],
            'unsupported scheme' => ['ftp://api.kitus.tech'],
            'scheme without host' => ['https://'],
            'query string' => [self::BASE_URL . '?x=1'],
            'fragment' => [self::BASE_URL . '#a'],
        ];
    }

    #[DataProvider('invalidBaseUrlProvider')]
    public function testConstructorRejectsInvalidBaseUrls(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The base URL must be an absolute http(s) URL without query string or fragment.');

        new KitusClient($url, self::TEST_TOKEN);
    }

    public function testEnvironmentIsInferredFromTheTokenPrefix(): void
    {
        $sandbox = new KitusClient(self::BASE_URL, self::TEST_TOKEN);
        $live = new KitusClient(self::BASE_URL, 'live_' . str_repeat('b', 40));

        self::assertSame(Environment::Sandbox, $sandbox->environment());
        self::assertSame(Environment::Live, $live->environment());
    }

    public function testConstructorRejectsInvalidTokens(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The API token must start with "live_" or "test_".');

        new KitusClient(self::BASE_URL, 'prod_' . str_repeat('a', 40));
    }

    public function testDebugInfoMasksTheToken(): void
    {
        $client = new KitusClient(self::BASE_URL, self::TEST_TOKEN);

        $info = $client->__debugInfo();

        self::assertSame(self::BASE_URL, $info['baseUrl']);
        self::assertSame(Environment::Sandbox, $info['environment']);
        self::assertSame('test_****', $info['token']);
    }

    public function testVarDumpAndPrintRNeverContainTheFullToken(): void
    {
        $token = 'test_' . 'SUPERSECRET' . str_repeat('a', 20);
        $client = new KitusClient(self::BASE_URL, $token);

        ob_start();
        var_dump($client);
        $varDump = (string) ob_get_clean();

        $printR = (string) print_r($client, true);

        self::assertStringNotContainsString($token, $varDump);
        self::assertStringContainsString('test_****', $varDump);
        self::assertStringNotContainsString($token, $printR);
        self::assertStringContainsString('test_****', $printR);
    }
}
