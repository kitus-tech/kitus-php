<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The API token belongs to another environment than the base URL (error code WRONG_ENVIRONMENT).
 */
final class WrongEnvironmentException extends ApiException {}
