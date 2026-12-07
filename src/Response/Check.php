<?php

declare(strict_types=1);

namespace Kitus\Response;

use DateTimeImmutable;
use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Internal\Payload;
use ValueError;

/**
 * A VAT or company verification result, as returned by the Kitus API.
 *
 * `final` is false while the result can still change (attempts are in flight);
 * the final state then arrives through a webhook or through
 * `KitusClient::getCheck()`. An `unavailable` status is a normal answer,
 * never an error.
 */
final class Check
{
    /**
     * @param array<string, mixed> $data source-specific fields
     */
    public function __construct(
        public readonly string $id,
        public readonly CheckType $type,
        public readonly VatStatus|CompanyStatus $status,
        public readonly ?string $source,
        public readonly ?string $country,
        public readonly string $number,
        public readonly ?string $name,
        public readonly ?string $address,
        public readonly ?string $consultationNumber,
        public readonly ?DateTimeImmutable $checkedAt,
        public readonly bool $cached,
        public readonly bool $final,
        public readonly int $attempts,
        public readonly ?string $errorCode,
        public readonly array $data,
        public readonly ?Environment $environment,
    ) {}

    /**
     * Hydrates a check from the decoded "data" of an API response or of a
     * webhook event. Unknown fields are ignored; a missing or mistyped
     * required field, or an unknown type or status, raises an
     * UnexpectedResponseException.
     *
     * @param array<string, mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $payload = new Payload($data, 'check');

        $type = self::parseType($payload->requireString('type'));
        $statusValue = $payload->requireString('status');

        return new self(
            id: $payload->requireString('id'),
            type: $type,
            status: match ($type) {
                CheckType::Vat => self::parseVatStatus($statusValue),
                CheckType::Company => self::parseCompanyStatus($statusValue),
            },
            source: $payload->optionalString('source'),
            country: $payload->optionalString('country'),
            number: $payload->requireString('number'),
            name: $payload->optionalString('name'),
            address: $payload->optionalString('address'),
            consultationNumber: $payload->optionalString('consultation_number'),
            checkedAt: $payload->optionalDate('checked_at'),
            cached: $payload->requireBool('cached'),
            final: $payload->requireBool('final'),
            attempts: $payload->requireInt('attempts'),
            errorCode: $payload->optionalString('error_code'),
            data: $payload->optionalArray('data'),
            environment: self::parseEnvironment($payload->optionalString('environment')),
        );
    }

    public function isVat(): bool
    {
        return $this->type === CheckType::Vat;
    }

    public function isCompany(): bool
    {
        return $this->type === CheckType::Company;
    }

    public function vatStatus(): ?VatStatus
    {
        return $this->status instanceof VatStatus ? $this->status : null;
    }

    public function companyStatus(): ?CompanyStatus
    {
        return $this->status instanceof CompanyStatus ? $this->status : null;
    }

    /**
     * Whether the check carries a proof of self-liquidation (a VIES
     * consultation number) in the company's name: `data.proof` is true,
     * which the contract ties to the presence of a consultation number.
     *
     * When `data.proof` is absent, this falls back to the presence of a
     * consultation number.
     */
    public function hasProof(): bool
    {
        $proof = $this->data['proof'] ?? null;

        if (is_bool($proof)) {
            return $proof;
        }

        return $this->consultationNumber !== null;
    }

    private static function parseType(string $value): CheckType
    {
        try {
            return CheckType::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid check: field "type" is unknown: "%s".', $value),
                null,
            );
        }
    }

    private static function parseVatStatus(string $value): VatStatus
    {
        try {
            return VatStatus::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid check: field "status" is unknown for a VAT check: "%s".', $value),
                null,
            );
        }
    }

    private static function parseCompanyStatus(string $value): CompanyStatus
    {
        try {
            return CompanyStatus::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid check: field "status" is unknown for a company check: "%s".', $value),
                null,
            );
        }
    }

    private static function parseEnvironment(?string $value): ?Environment
    {
        if ($value === null) {
            return null;
        }

        try {
            return Environment::from($value);
        } catch (ValueError) {
            throw new UnexpectedResponseException(
                sprintf('Invalid check: field "environment" is unknown: "%s".', $value),
                null,
            );
        }
    }
}
