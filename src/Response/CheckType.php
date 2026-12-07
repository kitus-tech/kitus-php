<?php

declare(strict_types=1);

namespace Kitus\Response;

/**
 * The kind of verification a check performs.
 */
enum CheckType: string
{
    case Vat = 'vat';
    case Company = 'company';
}
