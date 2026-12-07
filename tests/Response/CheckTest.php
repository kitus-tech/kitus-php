<?php

declare(strict_types=1);

namespace Kitus\Tests\Response;

use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Response\Check;
use Kitus\Response\CheckType;
use Kitus\Response\CompanyStatus;
use Kitus\Response\VatStatus;
use Kitus\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckTest extends TestCase
{
    public function testHydratesTheFinalVatCheckFromTheContractExample(): void
    {
        $check = Check::fromArray(Fixtures::object('check-vat-final'));

        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $check->id);
        self::assertSame(CheckType::Vat, $check->type);
        self::assertSame(VatStatus::Valid, $check->status);
        self::assertSame(VatStatus::Valid, $check->vatStatus());
        self::assertNull($check->companyStatus());
        self::assertTrue($check->isVat());
        self::assertFalse($check->isCompany());
        self::assertSame('vies', $check->source);
        self::assertSame('FR', $check->country);
        self::assertSame('FR12345678901', $check->number);
        self::assertSame('LA POSTE', $check->name);
        self::assertNull($check->address);
        self::assertSame('WAPI26112609450000', $check->consultationNumber);
        self::assertSame('2026-11-26T09:45:00+00:00', $check->checkedAt?->format('c'));
        self::assertFalse($check->cached);
        self::assertTrue($check->final);
        self::assertSame(1, $check->attempts);
        self::assertNull($check->errorCode);
        self::assertSame([], $check->data);
        self::assertNull($check->environment);
    }

    public function testHydratesThePartialCompanyCheck(): void
    {
        $check = Check::fromArray(Fixtures::object('check-company-partial'));

        self::assertSame(CheckType::Company, $check->type);
        self::assertSame(CompanyStatus::Partial, $check->status);
        self::assertSame(CompanyStatus::Partial, $check->companyStatus());
        self::assertNull($check->vatStatus());
        self::assertTrue($check->isCompany());
        self::assertFalse($check->isVat());
        self::assertSame('fr_sirene', $check->source);
        self::assertSame('FR', $check->country);
        self::assertSame('35600000000019', $check->number);
        self::assertSame('34 ALLEE DE TURBIGO 75019 PARIS', $check->address);
        self::assertNull($check->consultationNumber);
        self::assertSame('2026-11-26T09:45:00+00:00', $check->checkedAt?->format('c'));
        self::assertFalse($check->cached);
        self::assertTrue($check->final);
        self::assertSame(1, $check->attempts);
        self::assertNull($check->errorCode);
        self::assertSame(
            ['naf' => '5310Z', 'diffusion' => 'P', 'missing_fields' => ['headcount']],
            $check->data,
        );
    }

    public function testHydratesThePendingCheck(): void
    {
        $check = Check::fromArray(Fixtures::object('check-pending'));

        self::assertSame(CheckType::Vat, $check->type);
        self::assertSame(VatStatus::Pending, $check->status);
        self::assertFalse($check->final);
        self::assertNull($check->checkedAt);
        self::assertSame(0, $check->attempts);
        self::assertSame('DE', $check->country);
    }

    public function testHydratesTheNotSupportedCheckWithoutSource(): void
    {
        $check = Check::fromArray(Fixtures::object('check-not-supported'));

        self::assertSame(CheckType::Company, $check->type);
        self::assertSame(CompanyStatus::NotSupported, $check->status);
        self::assertNull($check->source);
        self::assertTrue($check->final);
        self::assertSame(0, $check->attempts);
        self::assertSame('BE', $check->country);
    }

    public function testReadsTheEnvironmentFieldWhenPresent(): void
    {
        $data = self::vatFixture();
        $data['environment'] = 'live';

        self::assertSame(Environment::Live, Check::fromArray($data)->environment);
    }

    public function testHydratesACheckWithEnvironmentFromTheFixture(): void
    {
        $check = Check::fromArray(Fixtures::object('check-vat-final-environment'));

        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $check->id);
        self::assertSame(Environment::Live, $check->environment);
        self::assertTrue($check->hasProof());
        self::assertSame('WAPI26112609450000', $check->consultationNumber);
    }

    public function testAnUnknownEnvironmentIsRejected(): void
    {
        $data = self::vatFixture();
        $data['environment'] = 'prod';

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid check: field "environment" is unknown: "prod".');

        Check::fromArray($data);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function unknownStatusProvider(): array
    {
        return [
            'a company status on a vat check' => [
                [...self::vatFixture(), 'status' => 'active'],
                'Invalid check: field "status" is unknown for a VAT check: "active".',
            ],
            'a vat status on a company check' => [
                [...Fixtures::object('check-company-partial'), 'status' => 'valid'],
                'Invalid check: field "status" is unknown for a company check: "valid".',
            ],
            'an unknown status' => [
                [...self::vatFixture(), 'status' => 'bogus'],
                'Invalid check: field "status" is unknown for a VAT check: "bogus".',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('unknownStatusProvider')]
    public function testAnUnknownStatusIsRejected(array $data, string $message): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        Check::fromArray($data);
    }

    public function testAnUnknownTypeIsRejected(): void
    {
        $data = self::vatFixture();
        $data['type'] = 'invoice';

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid check: field "type" is unknown: "invoice".');

        Check::fromArray($data);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function missingFieldProvider(): array
    {
        $fields = ['id', 'type', 'status', 'number', 'cached', 'attempts', 'final'];

        $cases = [];

        foreach ($fields as $field) {
            $cases['missing ' . $field] = [$field, sprintf('Invalid check: field "%s" is missing.', $field)];
        }

        return $cases;
    }

    #[DataProvider('missingFieldProvider')]
    public function testAMissingRequiredFieldIsRejected(string $field, string $message): void
    {
        $data = self::vatFixture();
        unset($data[$field]);

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        Check::fromArray($data);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function mistypedFieldProvider(): array
    {
        return [
            'id not a string' => ['id', 42, 'Invalid check: field "id" must be a non-empty string.'],
            'number null' => ['number', null, 'Invalid check: field "number" is missing.'],
            'number empty string' => ['number', '', 'Invalid check: field "number" must be a non-empty string.'],
            'cached not a boolean' => ['cached', 'yes', 'Invalid check: field "cached" must be a boolean.'],
            'final not a boolean' => ['final', 'no', 'Invalid check: field "final" must be a boolean.'],
            'attempts not an integer' => ['attempts', '1', 'Invalid check: field "attempts" must be an integer.'],
            'checked_at not a date' => ['checked_at', 'hier', 'Invalid check: field "checked_at" is not a readable ISO 8601 date.'],
            'checked_at not a string' => ['checked_at', 12345, 'Invalid check: field "checked_at" must be a non-empty string.'],
            'data not an object' => ['data', ['nested'], 'Invalid check: field "data" must be a JSON object.'],
            'source not a string' => ['source', ['vies'], 'Invalid check: field "source" must be a string.'],
        ];
    }

    #[DataProvider('mistypedFieldProvider')]
    public function testAMistypedFieldIsRejected(string $field, mixed $value, string $message): void
    {
        $data = self::vatFixture();
        $data[$field] = $value;

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        Check::fromArray($data);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $data = self::vatFixture();
        $data['totally_unknown'] = ['whatever' => true];

        $check = Check::fromArray($data);

        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $check->id);
        self::assertSame(VatStatus::Valid, $check->status);
    }

    public function testAnAbsentDataFieldYieldsAnEmptyArray(): void
    {
        $data = self::vatFixture();
        unset($data['data']);

        self::assertSame([], Check::fromArray($data)->data);
    }

    public function testHasProofIsTrueWhenDataProofIsTrue(): void
    {
        $data = self::vatFixture();
        $data['data'] = ['proof' => true];

        self::assertTrue(Check::fromArray($data)->hasProof());
    }

    public function testHasProofIsFalseWhenDataProofIsFalse(): void
    {
        $data = self::vatFixture();
        $data['data'] = ['proof' => false];

        self::assertFalse(Check::fromArray($data)->hasProof());
    }

    public function testHasProofFallsBackToTheConsultationNumberWhenDataProofIsAbsent(): void
    {
        $data = self::vatFixture();

        self::assertTrue(Check::fromArray($data)->hasProof());
    }

    public function testHasProofIsFalseWhenDataProofIsAbsentAndNoConsultationNumber(): void
    {
        $data = self::vatFixture();
        $data['consultation_number'] = null;

        self::assertFalse(Check::fromArray($data)->hasProof());
    }

    public function testHasProofIsTrueWhenDataProofIsTrueEvenWithoutAConsultationNumber(): void
    {
        $data = self::vatFixture();
        $data['consultation_number'] = null;
        $data['data'] = ['proof' => true];

        self::assertTrue(Check::fromArray($data)->hasProof());
    }

    /**
     * @return array<string, mixed>
     */
    private static function vatFixture(): array
    {
        return Fixtures::object('check-vat-final');
    }
}
