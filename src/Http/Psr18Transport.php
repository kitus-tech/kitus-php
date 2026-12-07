<?php

declare(strict_types=1);

namespace Kitus\Http;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Kitus\Exception\InvalidArgumentException;
use Kitus\Exception\NetworkException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Throwable;

/**
 * The production transport, built on a PSR-18 HTTP client.
 *
 * Anything that is not injected is discovered through php-http/discovery on the first send(),
 * never in the constructor. HTTP error responses (4xx, 5xx) are returned, not thrown.
 */
final class Psr18Transport implements Transport
{
    private ?ClientInterface $client;

    private ?RequestFactoryInterface $requestFactory;

    private ?StreamFactoryInterface $streamFactory;

    public function __construct(
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $this->client = $client;
        $this->requestFactory = $requestFactory;
        $this->streamFactory = $streamFactory;
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $psrRequest = $this->buildRequest($request);

        try {
            $psrResponse = $this->client()->sendRequest($psrRequest);
        } catch (ClientExceptionInterface $e) {
            throw new NetworkException('Unable to reach the Kitus API: ' . $e->getMessage(), null, [], $e);
        }

        return $this->toResponse($psrResponse);
    }

    private function buildRequest(TransportRequest $request): RequestInterface
    {
        $psrRequest = $this->requestFactory()->createRequest($request->method, $request->url);

        foreach ($request->headers as $name => $value) {
            $psrRequest = $psrRequest->withHeader($name, $value);
        }

        if ($request->body !== null) {
            $psrRequest = $psrRequest->withBody($this->streamFactory()->createStream($request->body));
        }

        return $psrRequest;
    }

    private function toResponse(ResponseInterface $response): TransportResponse
    {
        $headers = [];

        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower($name)] = array_values($values);
        }

        return new TransportResponse(
            $response->getStatusCode(),
            $headers,
            (string) $response->getBody(),
        );
    }

    private function client(): ClientInterface
    {
        if ($this->client === null) {
            try {
                $this->client = Psr18ClientDiscovery::find();
            } catch (Throwable $e) {
                throw new InvalidArgumentException(
                    'No PSR-18 HTTP client found. Install one (for example symfony/http-client or guzzlehttp/guzzle) or pass it to the constructor.',
                    previous: $e,
                );
            }
        }

        return $this->client;
    }

    private function requestFactory(): RequestFactoryInterface
    {
        if ($this->requestFactory === null) {
            try {
                $this->requestFactory = Psr17FactoryDiscovery::findRequestFactory();
            } catch (Throwable $e) {
                throw new InvalidArgumentException(
                    'No PSR-17 request factory found. Install one (for example nyholm/psr7) or pass it to the constructor.',
                    previous: $e,
                );
            }
        }

        return $this->requestFactory;
    }

    private function streamFactory(): StreamFactoryInterface
    {
        if ($this->streamFactory === null) {
            try {
                $this->streamFactory = Psr17FactoryDiscovery::findStreamFactory();
            } catch (Throwable $e) {
                throw new InvalidArgumentException(
                    'No PSR-17 stream factory found. Install one (for example nyholm/psr7) or pass it to the constructor.',
                    previous: $e,
                );
            }
        }

        return $this->streamFactory;
    }
}
