# Changelog

All notable changes to `kitus/kitus-php` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-07

### Added

- Package skeleton and client construction
- HTTP transport (PSR-18), FakeTransport and API exceptions
- Webhook signature verification (WebhookVerifier)
- Typed responses (Check, CombinedCheck, Status)
- API methods: vat, lastValidVat, company, check, getCheck, status
- Combined check consistency tolerates unknown values
- MIT license
- Complete README
- Error codes (`Kitus\ErrorCode`): string constants for the full contract enum (check codes and API codes), immutable, read as plain strings
- Strict error envelope reading: every non-2xx response must carry `{"error": {"code", "message", "details"}}`; a malformed error body raises `UnexpectedResponseException`
- `proof` parameter on `vat()`, `lastValidVat()` and `check()` for the proof of self-liquidation (a VIES consultation number): a cached answer is only accepted when it was obtained with the company's own VAT number; otherwise a real call is made
- `Check::hasProof()`: true when the check carries a proof (`data.proof` is true), falling back to the presence of a consultation number when `data.proof` is absent
- Top-level `environment` on `GET /status`, read into `Status::$environment` (nullable)
- `data.environment` on `Check` remains available (nullable), with a fixture where it is present

### Changed

- 5xx responses are always an `UnavailableException`, even when the body is unreadable (a proxy's HTML page, an empty body, JSON without an envelope): the envelope's code and details are kept when it is readable, otherwise the exception carries no code and no details
