<?php

declare(strict_types=1);

namespace Kitus\Testing;

use Kitus\Exception\NetworkException;
use Kitus\Http\Transport;
use Kitus\Http\TransportRequest;
use Kitus\Http\TransportResponse;
use LogicException;

/**
 * A scripted transport for application tests.
 *
 * Responses are returned in the order they were queued (FIFO); every request sent through
 * this transport is recorded and available through requests() and lastRequest().
 *
 * Example, in an application test:
 *
 *     $transport = new FakeTransport();
 *     $transport->pushJson(200, ['data' => ['id' => 'chk_1', 'status' => 'final']]);
 *     $transport->pushJson(202, ['data' => ['id' => 'chk_1', 'status' => 'pending']]);
 *     $transport->pushNetworkError('Connection refused');
 *
 *     $client = new KitusClient('https://api.kitus.tech', 'test_…', $transport);
 */
final class FakeTransport implements Transport
{
    /**
     * @var list<TransportResponse|NetworkException>
     */
    private array $queue = [];

    /**
     * @var list<TransportRequest>
     */
    private array $requests = [];

    /**
     * @throws LogicException when the queue of responses is empty
     */
    public function send(TransportRequest $request): TransportResponse
    {
        $this->requests[] = $request;

        if ($this->queue === []) {
            throw new LogicException(sprintf(
                'FakeTransport has no queued response for %s %s.',
                $request->method,
                $request->url,
            ));
        }

        $queued = array_shift($this->queue);

        if ($queued instanceof NetworkException) {
            throw $queued;
        }

        return $queued;
    }

    /**
     * Queues a raw response.
     */
    public function push(TransportResponse $response): self
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * Queues a JSON response.
     *
     * @param array<mixed> $body
     * @param array<string, list<string>> $headers
     */
    public function pushJson(int $status, array $body, array $headers = []): self
    {
        return $this->push(new TransportResponse(
            $status,
            $headers,
            json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ));
    }

    /**
     * Queues a network error: the next send() throws a NetworkException with this message.
     */
    public function pushNetworkError(string $message = 'Connection refused'): self
    {
        $this->queue[] = new NetworkException($message);

        return $this;
    }

    /**
     * The requests sent through this transport, in order.
     *
     * @return list<TransportRequest>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * The last request sent through this transport, or null when none was sent.
     */
    public function lastRequest(): ?TransportRequest
    {
        if ($this->requests === []) {
            return null;
        }

        return $this->requests[count($this->requests) - 1];
    }
}
