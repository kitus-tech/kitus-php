<?php

declare(strict_types=1);

namespace Kitus\Exception;

use RuntimeException;

/**
 * An error returned by the Kitus API or raised while calling it.
 */
class ApiException extends RuntimeException implements KitusExceptionInterface
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        private readonly ?int $httpStatus,
        private readonly ?string $errorCode = null,
        private readonly array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The HTTP status of the API response, or null when the response was never received.
     */
    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * The error code returned by the API, if any.
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * The error details returned by the API, if any.
     *
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
