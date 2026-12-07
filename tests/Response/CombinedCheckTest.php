<?php

declare(strict_types=1);

namespace Kitus\Tests\Response;

use Kitus\Exception\UnexpectedResponseException;
use Kitus\Response\CheckType;
use Kitus\Response\CombinedCheck;
use Kitus\Response\CompanyStatus;
use Kitus\Response\NameMatch;
use Kitus\Response\SirenMatch;
use Kitus\Response\VatStatus;
use Kitus\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CombinedCheckTest extends TestCase
{
    public function testHydratesTheCombinedCheck(): void
    {
        $combined = CombinedCheck::fromArray(Fixtures::object('check-combined'));

        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $combined->vat->id);
        self::assertSame(CheckType::Vat, $combined->vat->type);
        self::assertSame(VatStatus::Valid, $combined->vat->status);
        self::assertTrue($combined->vat->final);

        self::assertSame('12345678900012', $combined->company->number);
        self::assertSame(CheckType::Company, $combined->company->type);
        self::assertSame(CompanyStatus::Active, $combined->company->status);
        self::assertTrue($combined->company->final);

        self::assertSame(SirenMatch::Match, $combined->consistency->sirenMatch);
        self::assertSame(NameMatch::Exact, $combined->consistency->nameMatch);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function missingFieldProvider(): array
    {
        $fields = ['vat', 'company', 'consistency'];

        $cases = [];

        foreach ($fields as $field) {
            $cases['missing ' . $field] = [$field, sprintf('Invalid combined check: field "%s" is missing.', $field)];
        }

        return $cases;
    }

    #[DataProvider('missingFieldProvider')]
    public function testAMissingFieldIsRejected(string $field, string $message): void
    {
        $data = Fixtures::object('check-combined');
        unset($data[$field]);

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        CombinedCheck::fromArray($data);
    }

    public function testAnUnknownSirenMatchIsReadAsUnknown(): void
    {
        $data = Fixtures::object('check-combined');
        $data['consistency']['siren_match'] = 'not_applicable';

        $combined = CombinedCheck::fromArray($data);

        self::assertSame(SirenMatch::Unknown, $combined->consistency->sirenMatch);
    }

    public function testAnUnknownNameMatchIsReadAsUnknown(): void
    {
        $data = Fixtures::object('check-combined');
        $data['consistency']['name_match'] = 'not_applicable';

        $combined = CombinedCheck::fromArray($data);

        self::assertSame(NameMatch::Unknown, $combined->consistency->nameMatch);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function missingConsistencyFieldProvider(): array
    {
        return [
            'missing siren_match' => ['siren_match', 'Invalid consistency: field "siren_match" is missing.'],
            'missing name_match' => ['name_match', 'Invalid consistency: field "name_match" is missing.'],
        ];
    }

    #[DataProvider('missingConsistencyFieldProvider')]
    public function testAMissingConsistencyFieldIsRejected(string $field, string $message): void
    {
        $data = Fixtures::object('check-combined');
        unset($data['consistency'][$field]);

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        CombinedCheck::fromArray($data);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mistypedConsistencyFieldProvider(): array
    {
        return [
            'non-string siren_match' => ['siren_match', 'Invalid consistency: field "siren_match" must be a non-empty string.'],
            'non-string name_match' => ['name_match', 'Invalid consistency: field "name_match" must be a non-empty string.'],
        ];
    }

    #[DataProvider('mistypedConsistencyFieldProvider')]
    public function testAMistypedConsistencyFieldIsRejected(string $field, string $message): void
    {
        $data = Fixtures::object('check-combined');
        $data['consistency'][$field] = 42;

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);

        CombinedCheck::fromArray($data);
    }
}
