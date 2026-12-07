<?php

declare(strict_types=1);

namespace Kitus\Tests\Response;

use DateTimeImmutable;
use Kitus\Environment;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Response\Check;
use Kitus\Response\VatStatus;
use Kitus\Tests\Support\Fixtures;
use Kitus\Webhook\WebhookEvent;
use PHPUnit\Framework\TestCase;

final class WebhookEventCheckTest extends TestCase
{
    public function testTheCheckIsReturnedForACheckEvent(): void
    {
        $event = self::event(WebhookEvent::CHECK_FINALIZED, Fixtures::object('check-vat-final'));

        $check = $event->check();

        self::assertInstanceOf(Check::class, $check);
        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $check->id);
        self::assertSame(VatStatus::Valid, $check->status);
    }

    public function testTheCheckIsNullForANonCheckEvent(): void
    {
        $event = self::event('invoice.status_changed', ['invoice_id' => 'inv_1']);

        self::assertNull($event->check());
    }

    public function testAnInvalidCheckOnACheckEventIsRejected(): void
    {
        $event = self::event(WebhookEvent::CHECK_FINALIZED, ['id' => 'chk_1']);

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Invalid check: field "type" is missing.');

        $event->check();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function event(string $type, array $data): WebhookEvent
    {
        return new WebhookEvent(
            id: 'evt_01j2n3p4q5r6s7t8v9w0x1y2z3',
            type: $type,
            environment: Environment::Live,
            createdAt: new DateTimeImmutable('2026-12-01T10:00:00Z'),
            data: $data,
        );
    }
}
