<?php

declare(strict_types=1);

namespace Kitus\Exception;

use RuntimeException;

/**
 * A webhook delivery was rejected: a header was missing, the timestamp was
 * invalid or outside the tolerance window, or the signature did not match.
 *
 * Neither the webhook secret nor any signature is ever included in the message.
 */
final class SignatureVerificationException extends RuntimeException implements KitusExceptionInterface {}
