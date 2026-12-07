<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The request could not be completed: no response was received from the API.
 */
final class NetworkException extends UnavailableException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        ?string $errorCode = null,
        array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, null, $errorCode, $details, $previous);
    }
}
