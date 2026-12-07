<?php

declare(strict_types=1);

namespace Kitus\Response;

/**
 * The status of a company check. `unavailable`, `pending` and `not_supported`
 * are normal answers, never errors.
 */
enum CompanyStatus: string
{
    case Active = 'active';
    case Ceased = 'ceased';
    case Partial = 'partial';
    case NotFound = 'not_found';
    case Unavailable = 'unavailable';
    case NotSupported = 'not_supported';
    case Pending = 'pending';
}
