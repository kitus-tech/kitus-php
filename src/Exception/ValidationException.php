<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The request was rejected by the API (HTTP 422); see getDetails() for the field errors.
 */
final class ValidationException extends ApiException {}
