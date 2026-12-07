<?php

declare(strict_types=1);

namespace Kitus\Exception;

final class RateLimitException extends ApiException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        ?int $httpStatus,
        ?string $errorCode = null,
        array $details = [],
        ?\Throwable $previous = null,
        private readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $httpStatus, $errorCode, $details, $previous);
    }

    /**
     * The value of the Retry-After header in seconds, or null when the header was absent or not numeric.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
