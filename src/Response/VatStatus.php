<?php

declare(strict_types=1);

namespace Kitus\Response;

/**
 * The status of a VAT check. `unavailable` and `pending` are normal answers,
 * never errors.
 */
enum VatStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Unavailable = 'unavailable';
    case Pending = 'pending';
}
