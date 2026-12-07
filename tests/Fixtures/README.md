# Fixtures

JSON fixtures used by the response hydration and client method tests.

- `check-vat-final.json` — the `data` of the `checkFinalized` webhook example in
  `docs/openapi.yaml` (the only complete example of a `Check` in the contract):
  a final VAT check, `valid`, from VIES.
- `check-vat-final-environment.json` — the same example with the optional
  `environment` field present (`live`) and the `data.proof` marker set,
  mirroring a check served on live.
- `check-company-partial.json` — built from the `Check` schema (the contract has
  no example for a company check): a final Sirene company check, `partial`,
  with source-specific `data` fields (NAF, diffusion, missing fields).
- `check-pending.json` — built from the `Check` schema: a VAT check still in
  flight (`final: false`, `checked_at: null`, `attempts: 0`).
- `check-not-supported.json` — built from the `Check` schema: a company check
  for a known country without source (`not_supported`, `source: null`,
  `attempts: 0`).
- `check-combined.json` — built from the `CombinedCheck`, `Check` and
  `Consistency` schemas.
- `status.json` — built from the `SourceStatus` schema: the `data` of
  `GET /status`, a list of source statuses (the last entry has no `circuit`).
