<?php

declare(strict_types=1);

namespace Kitus\Tests\Testing;

use Kitus\Exception\NetworkException;
use Kitus\Http\TransportRequest;
use Kitus\Http\TransportResponse;
use Kitus\Testing\FakeTransport;
use LogicException;
use PHPUnit\Framework\TestCase;

final class FakeTransportTest extends TestCase
{
    private function createRequest(string $method = 'GET', string $url = 'https://api.kitus.tech/status'): TransportRequest
    {
        return new TransportRequest($method, $url, ['Accept' => 'application/json']);
    }

    public function testReturnsResponsesInFifoOrder(): void
    {
        $transport = new FakeTransport();
        $transport->push(new TransportResponse(200, [], 'first'));
        $transport->push(new TransportResponse(202, [], 'second'));

        self::assertSame('first', $transport->send($this->createRequest())->body);
        self::assertSame('second', $transport->send($this->createRequest())->body);
    }

    public function testRecordsEveryRequestSentThroughIt(): void
    {
        $transport = new FakeTransport();
        $transport->push(new TransportResponse(200, [], 'a'));
        $transport->push(new TransportResponse(200, [], 'b'));

        $first = $this->createRequest('GET', 'https://api.kitus.tech/one');
        $second = $this->createRequest('POST', 'https://api.kitus.tech/two');
        $transport->send($first);
        $transport->send($second);

        self::assertSame([$first, $second], $transport->requests());
        self::assertSame($second, $transport->lastRequest());
    }

    public function testLastRequestIsNullWhenNothingWasSent(): void
    {
        self::assertNull((new FakeTransport())->lastRequest());
        self::assertSame([], (new FakeTransport())->requests());
    }

    public function testPushJsonQueuesAnEncodedJsonBody(): void
    {
        $transport = new FakeTransport();
        $transport->pushJson(202, ['data' => ['id' => 'c_1', 'status' => 'pending']], ['Retry-After' => ['30']]);

        $response = $transport->send($this->createRequest('POST', 'https://api.kitus.tech/vat/checks'));

        self::assertSame(202, $response->status);
        self::assertSame(
            ['data' => ['id' => 'c_1', 'status' => 'pending']],
            json_decode($response->body, true, 512, JSON_THROW_ON_ERROR),
        );
        self::assertSame('30', $response->header('Retry-After'));
    }

    public function testPushNetworkErrorMakesTheNextSendThrow(): void
    {
        $transport = new FakeTransport();
        $transport->pushNetworkError();

        try {
            $transport->send($this->createRequest());
            self::fail('A NetworkException was expected.');
        } catch (NetworkException $e) {
            self::assertSame('Connection refused', $e->getMessage());
        }

        self::assertCount(1, $transport->requests());
    }

    public function testSendThrowsALogicExceptionWhenTheQueueIsEmpty(): void
    {
        $transport = new FakeTransport();
        $request = $this->createRequest('POST', 'https://api.kitus.tech/vat/checks');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('FakeTransport has no queued response for POST https://api.kitus.tech/vat/checks.');

        $transport->send($request);
    }

    public function testTheEmptyQueueErrorStillRecordsTheRequest(): void
    {
        $transport = new FakeTransport();
        $request = $this->createRequest();

        try {
            $transport->send($request);
            self::fail('A LogicException was expected.');
        } catch (LogicException) {
            self::assertSame([$request], $transport->requests());
        }
    }
}
