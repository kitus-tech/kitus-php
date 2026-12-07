<?php

declare(strict_types=1);

namespace Kitus\Tests\Webhook;

use DateTimeImmutable;
use InvalidArgumentException;
use Kitus\Environment;
use Kitus\Exception\SignatureVerificationException;
use Kitus\Exception\UnexpectedResponseException;
use Kitus\Webhook\WebhookEvent;
use Kitus\Webhook\WebhookVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookVerifierTest extends TestCase
{
    /**
     * Reference vector, hardcoded on purpose (never recomputed in the tests).
     */
    private const SECRET = 'whsec_test_secret';

    private const TIMESTAMP = '1796119200';

    private const PAYLOAD = '{"id":"evt_01jfakeevent000000000000000","type":"check.finalized","environment":"sandbox","created_at":"2026-12-01T10:00:00Z","data":{"id":"chk_01jfakecheck000000000000000","status":"valid"}}';

    private const SIGNATURE = '09bd78190f0da219b6ca115fed46aeaa8bb600a439616c8f55d68a11bc00115e';

    private WebhookVerifier $verifier;

    protected function setUp(): void
    {
        $this->verifier = new WebhookVerifier(self::SECRET);
    }

    public function testTheReferenceVectorYieldsTheExpectedEvent(): void
    {
        $event = $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP);

        self::assertSame('evt_01jfakeevent000000000000000', $event->id);
        self::assertSame(WebhookEvent::CHECK_FINALIZED, $event->type);
        self::assertSame(Environment::Sandbox, $event->environment);
        self::assertInstanceOf(DateTimeImmutable::class, $event->createdAt);
        self::assertSame('2026-12-01T10:00:00+00:00', $event->createdAt->format('c'));
        self::assertSame(['id' => 'chk_01jfakecheck000000000000000', 'status' => 'valid'], $event->data);
    }

    public function testAnUppercaseSignatureIsAccepted(): void
    {
        $event = $this->verifier->verify(self::PAYLOAD, strtoupper(self::SIGNATURE), self::TIMESTAMP, (int) self::TIMESTAMP);

        self::assertSame('evt_01jfakeevent000000000000000', $event->id);
    }

    public function testAWrongSignatureIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Signature header does not match the payload.');

        $this->verifier->verify(self::PAYLOAD, str_repeat('0', 64), self::TIMESTAMP, (int) self::TIMESTAMP);
    }

    public function testAWrongSecretIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Signature header does not match the payload.');

        (new WebhookVerifier('whsec_another_secret'))->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP);
    }

    public function testAPayloadModifiedByOneByteIsRejected(): void
    {
        $payload = substr(self::PAYLOAD, 0, -1) . 'X'; // the last byte is modified

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Signature header does not match the payload.');

        $this->verifier->verify($payload, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP);
    }

    public function testAChangedTimestampIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Signature header does not match the payload.');

        $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, (string) ((int) self::TIMESTAMP + 1), (int) self::TIMESTAMP);
    }

    public function testATimestampAtThePastToleranceBoundaryIsAccepted(): void
    {
        // The timestamp is now - 300 with the default tolerance of 300 seconds.
        $event = $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP + 300);

        self::assertSame('evt_01jfakeevent000000000000000', $event->id);
    }

    public function testATimestampTooOldIsRejected(): void
    {
        // The timestamp is now - 301 with the default tolerance of 300 seconds.
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Timestamp header is outside the tolerance window.');

        $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP + 301);
    }

    public function testATimestampTooFarInTheFutureIsRejected(): void
    {
        // The timestamp is now + 301 with the default tolerance of 300 seconds.
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Timestamp header is outside the tolerance window.');

        $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, (int) self::TIMESTAMP - 301);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTimestampProvider(): array
    {
        return [
            'empty' => [''],
            'letters' => ['12a'],
            'negative' => ['-5'],
            'leading space' => [' 1796119200'],
        ];
    }

    #[DataProvider('invalidTimestampProvider')]
    public function testAnInvalidTimestampIsRejected(string $timestamp): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Timestamp header is not a valid Unix timestamp.');

        $this->verifier->verify(self::PAYLOAD, self::SIGNATURE, $timestamp, (int) self::TIMESTAMP);
    }

    public function testHeadersAreLookedUpCaseInsensitively(): void
    {
        $event = $this->verifier->verifyFromHeaders(self::PAYLOAD, [
            'x-KITUS-timestamp' => self::TIMESTAMP,
            'X-kItUs-SiGnAtUrE' => self::SIGNATURE,
        ], (int) self::TIMESTAMP);

        self::assertSame('evt_01jfakeevent000000000000000', $event->id);
    }

    public function testListHeaderValuesUseTheFirstElement(): void
    {
        $event = $this->verifier->verifyFromHeaders(self::PAYLOAD, [
            'X-Kitus-Timestamp' => [self::TIMESTAMP, self::TIMESTAMP],
            'X-Kitus-Signature' => [self::SIGNATURE, self::SIGNATURE],
        ], (int) self::TIMESTAMP);

        self::assertSame('evt_01jfakeevent000000000000000', $event->id);
    }

    public function testAMissingSignatureHeaderIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Signature header is missing.');

        $this->verifier->verifyFromHeaders(self::PAYLOAD, ['X-Kitus-Timestamp' => self::TIMESTAMP], (int) self::TIMESTAMP);
    }

    public function testAMissingTimestampHeaderIsRejected(): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('The X-Kitus-Timestamp header is missing.');

        $this->verifier->verifyFromHeaders(self::PAYLOAD, ['X-Kitus-Signature' => self::SIGNATURE], (int) self::TIMESTAMP);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodyProvider(): array
    {
        return [
            'body is not JSON' => ['not a JSON body'],
            'body is a JSON array' => ['[{"id":"evt_01jfakeevent000000000000000"}]'],
            'id without the evt_ prefix' => [str_replace('evt_01jfakeevent000000000000000', '01jfakeevent000000000000000', self::PAYLOAD)],
            'unknown environment' => [str_replace('"sandbox"', '"prod"', self::PAYLOAD)],
            'unreadable created_at' => [str_replace('"2026-12-01T10:00:00Z"', '"hier"', self::PAYLOAD)],
            'data missing' => [str_replace(',"data":{"id":"chk_01jfakecheck000000000000000","status":"valid"}', '', self::PAYLOAD)],
        ];
    }

    #[DataProvider('invalidBodyProvider')]
    public function testAValidSignatureWithAnInvalidBodyIsRejected(string $payload): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->verifier->verify($payload, self::sign($payload), self::TIMESTAMP, (int) self::TIMESTAMP);
    }

    public function testAnEmptySecretIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The webhook secret must not be empty.');

        new WebhookVerifier('');
    }

    public function testAToleranceBelowOneSecondIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The webhook timestamp tolerance must be at least 1 second.');

        new WebhookVerifier(self::SECRET, 0);
    }

    /**
     * @return array<string, array{callable(): WebhookEvent}>
     */
    public static function rejectionProvider(): array
    {
        $now = (int) self::TIMESTAMP;

        return [
            'wrong signature' => [fn(): WebhookEvent => (new WebhookVerifier(self::SECRET))->verify(self::PAYLOAD, str_repeat('0', 64), self::TIMESTAMP, $now)],
            'wrong secret' => [fn(): WebhookEvent => (new WebhookVerifier('whsec_another_secret'))->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, $now)],
            'timestamp outside the tolerance' => [fn(): WebhookEvent => (new WebhookVerifier(self::SECRET))->verify(self::PAYLOAD, self::SIGNATURE, self::TIMESTAMP, $now + 301)],
            'invalid body' => [fn(): WebhookEvent => (new WebhookVerifier(self::SECRET))->verify('not a JSON body', self::sign('not a JSON body'), self::TIMESTAMP, $now)],
            'missing signature header' => [fn(): WebhookEvent => (new WebhookVerifier(self::SECRET))->verifyFromHeaders(self::PAYLOAD, ['X-Kitus-Timestamp' => self::TIMESTAMP], $now)],
            'missing timestamp header' => [fn(): WebhookEvent => (new WebhookVerifier(self::SECRET))->verifyFromHeaders(self::PAYLOAD, ['X-Kitus-Signature' => self::SIGNATURE], $now)],
        ];
    }

    #[DataProvider('rejectionProvider')]
    public function testNoRejectionMessageLeaksTheSecretOrTheSignature(callable $reject): void
    {
        try {
            $reject();
            self::fail('A rejection was expected.');
        } catch (SignatureVerificationException | UnexpectedResponseException $e) {
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
            self::assertStringNotContainsString(self::SIGNATURE, $e->getMessage());
        }
    }

    public function testTheSecretNeverAppearsInVarDump(): void
    {
        ob_start();
        var_dump($this->verifier);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString(self::SECRET, $dump);
        self::assertStringContainsString('****', $dump);
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', self::TIMESTAMP . '.' . $payload, self::SECRET);
    }
}
