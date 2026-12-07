<?php

declare(strict_types=1);

namespace Kitus;

/**
 * The error codes returned by the Kitus API.
 *
 * Codes are string constants, not an enum: the API adds codes over time, so
 * the SDK reads the code as a plain string and never rejects an unknown one.
 * Only the code is ever used — the message is a translated string and is
 * never part of the control flow.
 *
 * Two groups:
 * - the check codes, used by the check's `error_code` field (FORMAT, CIRCUIT_OPEN, …)
 * - the API codes, used by the `{"error": {"code": "…"}}` envelope
 */
final class ErrorCode
{
    public const FORMAT = 'FORMAT';                          // number malformed — sold without a source call (check invalid or not_found)
    public const CIRCUIT_OPEN = 'CIRCUIT_OPEN';              // circuit breaker open — no attempt made
    public const INVALID_INPUT = 'INVALID_INPUT';            // definitively invalid number, VIES-side
    public const MS_MAX_CONCURRENT_REQ = 'MS_MAX_CONCURRENT_REQ';
    public const MS_MAX_CONCURRENT_REQ_TIME = 'MS_MAX_CONCURRENT_REQ_TIME';
    public const GLOBAL_MAX_CONCURRENT_REQ = 'GLOBAL_MAX_CONCURRENT_REQ';
    public const GLOBAL_MAX_CONCURRENT_REQ_TIME = 'GLOBAL_MAX_CONCURRENT_REQ_TIME';
    public const MS_UNAVAILABLE = 'MS_UNAVAILABLE';
    public const SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';
    public const TIMEOUT = 'TIMEOUT';
    public const IP_BLOCKED = 'IP_BLOCKED';
    public const INVALID_REQUESTER_INFO = 'INVALID_REQUESTER_INFO';
    public const VAT_BLOCKED = 'VAT_BLOCKED';
    public const INSEE_API_KEY_MISSING = 'INSEE_API_KEY_MISSING';
    public const INSEE_QUOTA = 'INSEE_QUOTA';
    public const INSEE_SERVER_ERROR = 'INSEE_SERVER_ERROR';
    public const INSEE_HTTP_ERROR = 'INSEE_HTTP_ERROR';      // unexpected 4xx from Sirene (the HTTP status is in data.http_status)

    public const UNAUTHENTICATED = 'UNAUTHENTICATED';        // 401 — missing, invalid or unattached token
    public const WRONG_ENVIRONMENT = 'WRONG_ENVIRONMENT';    // 401 — token prefix does not match the client environment
    public const VALIDATION_FAILED = 'VALIDATION_FAILED';    // 422 — unusable request (missing/mistyped field, forbidden value)
    public const NOT_FOUND = 'NOT_FOUND';                    // 404 — unknown route or missing resource
    public const METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';  // 405 — known route, disallowed method
    public const NO_VALID_CHECK = 'NO_VALID_CHECK';          // 404 — no valid check in the window
    public const RATE_LIMITED = 'RATE_LIMITED';              // 429 — client quota exceeded
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';          // 500 — internal error, no trace or internal detail
    public const REQUESTER_VAT_MISSING = 'REQUESTER_VAT_MISSING'; // 422 — proof requested without a resolved requester number
}
