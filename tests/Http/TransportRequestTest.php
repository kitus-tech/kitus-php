<?php

declare(strict_types=1);

namespace Kitus\Tests\Http;

use Kitus\Http\TransportRequest;
use PHPUnit\Framework\TestCase;

final class TransportRequestTest extends TestCase
{
    public function testVarDumpDoesNotContainTheAuthorizationValue(): void
    {
        $request = new TransportRequest(
            'POST',
            'https://api.kitus.tech/vat/checks',
            [
                'Authorization' => 'Bearer test_SUPERSECRET' . str_repeat('a', 20),
                'Accept' => 'application/json',
            ],
            '{"vat_number":"FR 123 456 789"}',
        );

        ob_start();
        var_dump($request);
        $varDump = (string) ob_get_clean();

        $printR = (string) print_r($request, true);

        self::assertStringNotContainsString('Bearer test_SUPERSECRET' . str_repeat('a', 20), $varDump);
        self::assertStringContainsString('Bearer ****', $varDump);
        self::assertStringContainsString('application/json', $varDump);
        self::assertStringContainsString('{"vat_number":"FR 123 456 789"}', $varDump);
        self::assertStringNotContainsString('Bearer test_SUPERSECRET' . str_repeat('a', 20), $printR);
        self::assertStringContainsString('Bearer ****', $printR);
    }
}
