<?php

declare(strict_types=1);

namespace Kitus\Tests\Http;

use Http\Client\Exception\TransferException;
use Http\Mock\Client as MockClient;
use Kitus\Exception\NetworkException;
use Kitus\Http\Psr18Transport;
use Kitus\Http\TransportRequest;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class Psr18TransportTest extends TestCase
{
    private function createTransport(MockClient $client): Psr18Transport
    {
        $factory = new Psr17Factory();

        return new Psr18Transport($client, $factory, $factory);
    }

    public function testSendsTheMethodUrlHeadersAndBodyToThePsr18Client(): void
    {
        $client = new MockClient(new Psr17Factory());
        $client->addResponse(new Response(200, ['Content-Type' => ['application/json']], '{"data":{}}'));

        $transport = $this->createTransport($client);
        $transport->send(new TransportRequest(
            'POST',
            'https://api.kitus.tech/vat/checks',
            [
                'Authorization' => 'Bearer test_token',
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'User-Agent' => 'kitus-php/0.1.0-dev PHP/8.1',
            ],
            '{"vat_number":"FR 123 456 789"}',
        ));

        $sent = $client->getLastRequest();
        self::assertInstanceOf(RequestInterface::class, $sent);

        self::assertSame('POST', $sent->getMethod());
        self::assertSame('https://api.kitus.tech/vat/checks', (string) $sent->getUri());
        self::assertSame('Bearer test_token', $sent->getHeaderLine('Authorization'));
        self::assertSame('application/json', $sent->getHeaderLine('Accept'));
        self::assertSame('application/json', $sent->getHeaderLine('Content-Type'));
        self::assertSame('kitus-php/0.1.0-dev PHP/8.1', $sent->getHeaderLine('User-Agent'));
        self::assertSame('{"vat_number":"FR 123 456 789"}', (string) $sent->getBody());
    }

    public function testConvertsThePsrResponseStatusHeadersAndBody(): void
    {
        $client = new MockClient(new Psr17Factory());
        $client->addResponse(new Response(202, ['X-Request-Id' => ['abc'], 'Set-Cookie' => ['a=1']], 'pending'));

        $transport = $this->createTransport($client);
        $response = $transport->send(new TransportRequest('GET', 'https://api.kitus.tech/checks/c_1', ['Accept' => 'application/json']));

        self::assertSame(202, $response->status);
        self::assertSame('pending', $response->body);
        self::assertSame(['x-request-id' => ['abc'], 'set-cookie' => ['a=1']], $response->headers);
        self::assertSame('abc', $response->header('x-request-id'));
        self::assertSame('a=1', $response->header('SET-COOKIE'));
    }

    public function testANetworkErrorBecomesANetworkExceptionWithTheOriginalInPrevious(): void
    {
        $client = new MockClient(new Psr17Factory());
        $client->addException(new TransferException('Connection refused'));

        $transport = $this->createTransport($client);

        try {
            $transport->send(new TransportRequest('GET', 'https://api.kitus.tech/status', []));
            self::fail('A NetworkException was expected.');
        } catch (NetworkException $e) {
            self::assertSame('Unable to reach the Kitus API: Connection refused', $e->getMessage());
            self::assertNull($e->getHttpStatus());
            self::assertInstanceOf(TransferException::class, $e->getPrevious());
        }
    }

    public function testAnHttpErrorResponseIsReturnedNotThrown(): void
    {
        $client = new MockClient(new Psr17Factory());
        $client->addResponse(new Response(500, [], 'oops'));

        $transport = $this->createTransport($client);
        $response = $transport->send(new TransportRequest('GET', 'https://api.kitus.tech/status', []));

        self::assertSame(500, $response->status);
        self::assertSame('oops', $response->body);
    }
}
