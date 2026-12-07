<?php

declare(strict_types=1);

namespace Kitus\Exception;

/**
 * The API returned a response the SDK cannot interpret (unreadable JSON, missing field, unknown value).
 */
final class UnexpectedResponseException extends ApiException {}
