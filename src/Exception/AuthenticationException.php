<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The API rejected the credentials (HTTP 401).
 */
final class AuthenticationException extends ApiException {}
