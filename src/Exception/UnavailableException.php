<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The API is temporarily unavailable (HTTP 5xx) or could not be reached at all.
 */
class UnavailableException extends ApiException {}
