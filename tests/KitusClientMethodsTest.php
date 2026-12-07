<?php

declare(strict_types=1);

namespace Kitus\Tests;

use Kitus\Environment;
use Kitus\Exception\ApiException;
use Kitus\Exception\AuthenticationException;
use Kitus\Exception\InvalidArgumentException;
use Kitus\Exception\NotFoundException;
use Kitus\Exception\ValidationException;
use Kitus\Http\TransportResponse;
use Kitus\KitusClient;
use Kitus\Response\SirenMatch;
use Kitus\Response\VatStatus;
use Kitus\Testing\FakeTransport;
use Kitus\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KitusClientMethodsTest extends TestCase
{
    private const BASE_URL = 'https://api.kitus.tech';
    private const TOKEN = 'test_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private FakeTransport $transport;

    private KitusClient $client;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->client = new KitusClient(self::BASE_URL, self::TOKEN, $this->transport);
    }

    public function testVatSendsTheExpectedRequestAndReturnsTheCheck(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $check = $this->client->vat('FR12345678901');

        self::assertSame('chk_01j2n3p4q5r6s7t8v9w0x1y2z3', $check->id);
        self::assertSame(VatStatus::Valid, $check->status);
        self::assertTrue($check->final);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/vat/check', $request->url);
        self::assertSame('{"vat":"FR12345678901"}', $request->body);
    }

    public function testVatWithFreshSendsFreshAndReturnsThePendingCheck(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-pending')]);

        $check = $this->client->vat('DE123456789', true);

        self::assertSame(VatStatus::Pending, $check->status);
        self::assertFalse($check->final);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"DE123456789","fresh":true}', $request->body);
    }

    public function testLastValidVatSendsTheExpectedRequestWithoutMaxAgeDays(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $check = $this->client->lastValidVat('FR12345678901');

        self::assertNotNull($check);
        self::assertSame(VatStatus::Valid, $check->status);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/vat/last-valid', $request->url);
        self::assertSame('{"vat":"FR12345678901"}', $request->body);
    }

    public function testLastValidVatSendsMaxAgeDaysWhenProvided(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->lastValidVat('FR12345678901', 7);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"FR12345678901","max_age_days":7}', $request->body);
    }

    public function testLastValidVatReturnsNullOn404(): void
    {
        $this->transport->pushJson(404, ['error' => ['code' => 'NO_VALID_CHECK', 'message' => 'No valid check in the window.', 'details' => []]]);

        self::assertNull($this->client->lastValidVat('FR12345678901'));
    }

    public function testVatWithProofSendsProofOnlyWhenTrue(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-pending')]);

        $this->client->vat('DE123456789', false, true);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"DE123456789","proof":true}', $request->body);
    }

    public function testVatWithoutProofOmitsTheProofKey(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->vat('FR12345678901');

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"FR12345678901"}', $request->body);
    }

    public function testVatWithFreshAndProofSendsBoth(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-pending')]);

        $this->client->vat('DE123456789', true, true);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"DE123456789","fresh":true,"proof":true}', $request->body);
    }

    public function testLastValidVatWithProofSendsProofOnlyWhenTrue(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->lastValidVat('FR12345678901', null, true);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"FR12345678901","proof":true}', $request->body);
    }

    public function testLastValidVatWithProofAndMaxAgeDaysSendsBoth(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->lastValidVat('FR12345678901', 7, true);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"FR12345678901","max_age_days":7,"proof":true}', $request->body);
    }

    public function testLastValidVatWithoutProofOmitsTheProofKey(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->lastValidVat('FR12345678901', 7);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('{"vat":"FR12345678901","max_age_days":7}', $request->body);
    }

    public function testLastValidVatWithProofReturnsNullOn404(): void
    {
        $this->transport->pushJson(404, ['error' => ['code' => 'NO_VALID_CHECK', 'message' => 'No valid check in the window.', 'details' => []]]);

        self::assertNull($this->client->lastValidVat('FR12345678901', null, true));
    }

    public function testCheckWithProofSendsProof(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-combined')]);

        $combined = $this->client->check('FR12345678901', 'FR', '12345678900012', false, true);

        self::assertTrue($combined->vat->final);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame(
            '{"vat":"FR12345678901","company":{"country":"FR","id":"12345678900012"},"proof":true}',
            $request->body,
        );
    }

    public function testCheckWithFreshAndProofSendsBoth(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-combined')]);

        $this->client->check('FR12345678901', 'FR', '12345678900012', true, true);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame(
            '{"vat":"FR12345678901","company":{"country":"FR","id":"12345678900012"},"fresh":true,"proof":true}',
            $request->body,
        );
    }

    public function testCompanySendsTheExpectedRequestAndReturnsThePendingCheck(): void
    {
        $data = Fixtures::object('check-pending');
        $data['type'] = 'company';

        $this->transport->pushJson(202, ['data' => $data]);

        $check = $this->client->company('FR', '12345678900012');

        self::assertTrue($check->isCompany());
        self::assertFalse($check->final);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/company/check', $request->url);
        self::assertSame('{"country":"FR","id":"12345678900012"}', $request->body);
    }

    public function testCheckSendsTheExpectedRequestAndReturnsTheCombinedCheck(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-combined')]);

        $combined = $this->client->check('FR12345678901', 'FR', '12345678900012', true);

        self::assertTrue($combined->vat->final);
        self::assertSame(SirenMatch::Match, $combined->consistency->sirenMatch);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/check', $request->url);
        self::assertSame(
            '{"vat":"FR12345678901","company":{"country":"FR","id":"12345678900012"},"fresh":true}',
            $request->body,
        );
    }

    public function testGetCheckSendsTheExpectedRequestAndReturnsTheCheck(): void
    {
        $this->transport->pushJson(202, ['data' => Fixtures::object('check-pending')]);

        $check = $this->client->getCheck('chk_01j2n3p4q5r6s7t8v9w0x1y2z5');

        self::assertFalse($check->final);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('GET', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/checks/chk_01j2n3p4q5r6s7t8v9w0x1y2z5', $request->url);
        self::assertNull($request->body);
    }

    public function testGetCheckWithAnEmptyIdIsRejected(): void
    {
        try {
            $this->client->getCheck('');
            self::fail('An InvalidArgumentException was expected.');
        } catch (InvalidArgumentException $e) {
            self::assertSame('The check identifier must not be empty.', $e->getMessage());
        }

        self::assertSame([], $this->transport->requests());
    }

    public function testGetCheckEncodesTheIdInThePath(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::object('check-vat-final')]);

        $this->client->getCheck('chk_01j2n3p4q5r6s7t8v9w0x1y2z3/slash');

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame(self::BASE_URL . '/api/v1/checks/chk_01j2n3p4q5r6s7t8v9w0x1y2z3%2Fslash', $request->url);
    }

    public function testGetCheckReturnsNotFoundOn404(): void
    {
        $this->transport->pushJson(404, ['error' => ['code' => 'NOT_FOUND', 'message' => 'The resource was not found.', 'details' => []]]);

        $this->expectException(NotFoundException::class);

        $this->client->getCheck('chk_01j2n3p4q5r6s7t8v9w0x1y2z9');
    }

    public function testStatusSendsTheExpectedRequestAndReturnsTheSourceStatuses(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::list('status')]);

        $status = $this->client->status();

        self::assertCount(3, $status->sources);
        self::assertSame('vies', $status->sources[0]->source);

        $request = $this->transport->lastRequest();
        self::assertNotNull($request);
        self::assertSame('GET', $request->method);
        self::assertSame(self::BASE_URL . '/api/v1/status', $request->url);
        self::assertNull($request->body);
    }

    public function testStatusReadsTheTopLevelEnvironment(): void
    {
        $this->transport->pushJson(200, ['environment' => 'live', 'data' => Fixtures::list('status')]);

        $status = $this->client->status();

        self::assertSame(Environment::Live, $status->environment);
    }

    public function testStatusWithoutEnvironmentYieldsNullEnvironment(): void
    {
        $this->transport->pushJson(200, ['data' => Fixtures::list('status')]);

        $status = $this->client->status();

        self::assertNull($status->environment);
    }

    /**
     * @return array<string, array{int, string, class-string<ApiException>}>
     */
    public static function errorProvider(): array
    {
        return [
            'http 401' => [401, '{"error":{"code":"UNAUTHENTICATED","message":"Unauthenticated.","details":{}}}', AuthenticationException::class],
            'http 422' => [422, '{"error":{"code":"VALIDATION_FAILED","message":"The given data was invalid.","details":{}}}', ValidationException::class],
        ];
    }

    /**
     * @param class-string<ApiException> $expected
     */
    #[DataProvider('errorProvider')]
    public function testAnErrorStatusYieldsTheMatchingException(int $status, string $body, string $expected): void
    {
        $this->transport->push(new TransportResponse($status, [], $body));

        $this->expectException($expected);

        $this->client->vat('FR12345678901');
    }
}
