<?php

declare(strict_types=1);

namespace Kitus\Http;

use Kitus\Exception\NetworkException;

/**
 * A minimal HTTP transport: it sends a request and returns the raw response, whatever the status.
 */
interface Transport
{
    /**
     * @throws NetworkException when the request cannot be completed
     */
    public function send(TransportRequest $request): TransportResponse;
}
