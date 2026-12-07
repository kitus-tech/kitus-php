<?php

declare(strict_types=1);

namespace Kitus\Tests\Response;

use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Response\Circuit;
use Kitus\Response\Status;
use Kitus\Tests\Support\Fixtures;
use PHPUnit\Framework\TestCase;

final class StatusTest extends TestCase
{
    public function testHydratesTheSourceStatuses(): void
    {
        $status = Status::fromList(Fixtures::list('status'));

        self::assertCount(3, $status->sources);

        $vies = $status->sources[0];
        self::assertSame('vies', $vies->source);
        self::assertSame('DE', $vies->country);
        self::assertSame('2026-11-26T09:45:00+00:00', $vies->lastSuccessAt?->format('c'));
        self::assertNull($vies->lastFailureAt);

        $viesCircuit = $vies->circuit;
        self::assertInstanceOf(Circuit::class, $viesCircuit);
        self::assertSame('closed', $viesCircuit->state);
        self::assertSame(0, $viesCircuit->secondsUntilReopen);

        $sirene = $status->sources[1];
        self::assertSame('fr_sirene', $sirene->source);
        self::assertSame('FR', $sirene->country);
        self::assertNull($sirene->lastSuccessAt);
        self::assertSame('2026-11-26T08:00:00+00:00', $sirene->lastFailureAt?->format('c'));

        $sireneCircuit = $sirene->circuit;
        self::assertInstanceOf(Circuit::class, $sireneCircuit);
        self::assertSame('open', $sireneCircuit->state);
        self::assertSame(300, $sireneCircuit->secondsUntilReopen);

        $local = $status->sources[2];
        self::assertSame('local', $local->source);
        self::assertNull($local->circuit);
    }

    public function testAnEmptyListYieldsNoSource(): void
    {
        self::assertSame([], Status::fromList([])->sources);
    }

    public function testHydratesTheEnvironmentWhenPresent(): void
    {
        $status = Status::fromList(Fixtures::list('status'), 'live');

        self::assertSame(Environment::Live, $status->environment);
    }

    public function testHydratesNoEnvironmentWhenAbsent(): void
    {
        self::assertNull(Status::fromList(Fixtures::list('status'))->environment);
    }

    public function testAnUnknownEnvironmentIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid status: field "environment" is unknown: "prod".');

        Status::fromList(Fixtures::list('status'), 'prod');
    }

    public function testAnEntryThatIsNotAnObjectIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid status: every source status must be a JSON object.');

        Status::fromList(['not an object']);
    }

    public function testAMissingCountryIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid source status: field "country" is missing.');

        Status::fromList([['source' => 'vies']]);
    }

    public function testAMissingCircuitStateIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid circuit: field "state" is missing.');

        Status::fromList([
            [
                'source' => 'vies',
                'country' => 'DE',
                'circuit' => ['seconds_until_reopen' => 0],
            ],
        ]);
    }
}
