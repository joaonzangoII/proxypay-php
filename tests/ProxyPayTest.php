<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use stic\ProxyPayPHP\Config;
use stic\ProxyPayPHP\Exception\ApiException;
use stic\ProxyPayPHP\Exception\ConfigurationException;
use stic\ProxyPayPHP\Exception\ProxyPayException;
use stic\ProxyPayPHP\PaymentParams;
use stic\ProxyPayPHP\ProxyPay;
use stic\ProxyPayPHP\ReferenceParams;

final class ProxyPayTest extends TestCase
{
    private const REFERENCE_PAYLOAD = [
        'reference' => [
            'amount' => '25000.00',
            'expiry_date' => '2026-01-15',
            'custom_fields' => ['invoice' => '2026/001'],
        ],
    ];

    public function testGeneratesReferenceAgainstSandbox(): void
    {
        $client = $this->clientWithResponses([
            new Response(201, ['Content-Type' => 'application/json'], json_encode(self::REFERENCE_PAYLOAD)),
        ]);

        $result = $client->generateReference(self::REFERENCE_PAYLOAD);

        $request = $this->lastRequest();

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.sandbox.proxypay.co.ao/references', (string) $request->getUri());
        $this->assertSame(
            'Basic ' . base64_encode('api:test-key'),
            $request->getHeaderLine('Authorization')
        );
        $this->assertSame(Config::ACCEPT_HEADER, $request->getHeaderLine('Accept'));
        $this->assertSame(self::REFERENCE_PAYLOAD, json_decode((string) $request->getBody(), true));
        $this->assertSame(self::REFERENCE_PAYLOAD, $result);
    }

    public function testAcceptsReferenceFieldsWithoutWrapper(): void
    {
        $client = $this->clientWithResponses([new Response(201, [], '{}')]);

        $client->generateReference([
            'amount' => '100.00',
            'expiry_date' => '2026-02-01',
        ]);

        $body = json_decode((string) $this->lastRequest()->getBody(), true);

        $this->assertSame('100.00', $body['reference']['amount']);
        $this->assertSame('2026-02-01', $body['reference']['expiry_date']);
    }

    public function testUsesProductionUrlWhenConfigured(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{}')], ['production' => true]);

        $client->getAllReferences();

        $this->assertStringStartsWith(
            'https://api.proxypay.co.ao/references',
            (string) $this->lastRequest()->getUri()
        );
    }

    public function testUsesCustomBaseUrlAndTimeout(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{}')], [
            'base_url' => 'https://proxy.local/',
        ]);

        $client->getAllReferences();

        $this->assertSame('https://proxy.local/references?limit=20&offset=0', (string) $this->lastRequest()->getUri());
        $this->assertSame('https://proxy.local', $client->config()->baseUrl());
    }

    public function testLegacyConfigKeysAreAccepted(): void
    {
        $client = new ProxyPay([
            'apikey' => 'legacy-key',
            'producao' => true,
            'certificate' => Config::defaultCertificatePath(),
        ]);

        $this->assertSame('legacy-key', $client->config()->apiKey());
        $this->assertSame(Config::PRODUCTION_URL, $client->config()->baseUrl());
    }

    public function testCustomCertificateIsUsed(): void
    {
        $certificate = sys_get_temp_dir() . '/proxypay-test-cert.pem';
        file_put_contents($certificate, 'test');

        try {
            $client = new ProxyPay(['api_key' => 'key', 'certificate' => $certificate]);

            $this->assertSame($certificate, $client->config()->certificate());
        } finally {
            unlink($certificate);
        }
    }

    public function testMissingCertificateFails(): void
    {
        $this->expectException(ConfigurationException::class);

        new ProxyPay(['api_key' => 'key', 'certificate' => '/missing/cert.pem']);
    }

    public function testMissingApiKeyFails(): void
    {
        $this->expectException(ConfigurationException::class);

        new ProxyPay(['api_key' => '   ']);
    }

    public function testGetAllReferencesSendsFilters(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{"references":[],"meta":{}}')]);

        $result = $client->getAllReferences([
            'limit' => 5,
            'offset' => 10,
            'status' => ReferenceParams::STATUS_PAID,
            'q' => '2015/01',
        ]);

        parse_str($this->lastRequest()->getUri()->getQuery(), $query);

        $this->assertSame(
            ['limit' => '5', 'offset' => '10', 'status' => 'paid', 'q' => '2015/01'],
            $query
        );
        $this->assertSame(['references' => [], 'meta' => []], $result);
    }

    public function testGetAllReferencesOmitsEmptyFilters(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{}')]);

        $client->getAllReferences();

        $this->assertSame('limit=20&offset=0', $this->lastRequest()->getUri()->getQuery());
    }

    public function testLegacyPositionalParamsAreSupported(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{}')]);

        $client->GetAllReferences([3, 1, 'active']);

        parse_str($this->lastRequest()->getUri()->getQuery(), $query);

        $this->assertSame(['limit' => '3', 'offset' => '1', 'status' => 'active'], $query);
    }

    public function testGetReferenceEncodesIdentifier(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{"reference":{}}')]);

        $client->getReference('8uVigNJ7Jj4hvVMdhQ');

        $this->assertSame(
            'https://api.sandbox.proxypay.co.ao/references/8uVigNJ7Jj4hvVMdhQ',
            (string) $this->lastRequest()->getUri()
        );
    }

    public function testEmptyIdentifierIsRejected(): void
    {
        $client = $this->clientWithResponses([]);

        $this->expectException(InvalidArgumentException::class);

        $client->getReference('  ');
    }

    public function testFetchNewPaymentsSendsValidQuery(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{"payments":[]}')]);

        $client->fetchNewPayments(['limit' => 50, 'wait' => 10, 'visibility_timeout' => 300]);

        parse_str($this->lastRequest()->getUri()->getQuery(), $query);

        $this->assertSame(
            ['n' => '50', 'wait' => '10', 'visibility_timeout' => '300'],
            $query
        );
    }

    public function testFetchNewPaymentsDefaults(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], '{}')]);

        $client->fetchNewPayments();

        $this->assertSame('n=100&wait=0', $this->lastRequest()->getUri()->getQuery());
    }

    public function testAcknowledgePaymentUsesDelete(): void
    {
        $client = $this->clientWithResponses([new Response(204)]);

        $client->acknowledgePayment('449500352608');

        $request = $this->lastRequest();

        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame(
            'https://api.sandbox.proxypay.co.ao/events/payments/449500352608',
            (string) $request->getUri()
        );
    }

    public function testAcknowledgeMultiplePaymentsSendsIds(): void
    {
        $client = $this->clientWithResponses([new Response(204)]);

        $client->acknowledgePayments(['449500352608', '449500352609']);

        $request = $this->lastRequest();

        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('https://api.sandbox.proxypay.co.ao/events/payments', (string) $request->getUri());
        $this->assertSame(
            ['ids' => ['449500352608', '449500352609']],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function testAcknowledgeWithoutIdsFails(): void
    {
        $client = $this->clientWithResponses([]);

        $this->expectException(InvalidArgumentException::class);

        $client->acknowledgePayments([]);
    }

    public function testLegacyAcknowledgeWithSingleId(): void
    {
        $client = $this->clientWithResponses([new Response(204)]);

        $client->AcknowledgePayments('449500352608');

        $this->assertSame(
            'https://api.sandbox.proxypay.co.ao/events/payments/449500352608',
            (string) $this->lastRequest()->getUri()
        );
    }

    public function testApiErrorIsThrownWithStatusAndBody(): void
    {
        $client = $this->clientWithResponses([
            new Response(422, [], '{"error":"Reference already exists"}'),
        ]);

        try {
            $client->generateReference(self::REFERENCE_PAYLOAD);
            $this->fail('An ApiException should have been thrown.');
        } catch (ApiException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame(['error' => 'Reference already exists'], $exception->getResponseBody());
            $this->assertStringContainsString('Reference already exists', $exception->getMessage());
        }
    }

    public function testApiErrorWithPlainTextBody(): void
    {
        $client = $this->clientWithResponses([new Response(503, [], 'Service Unavailable')]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('HTTP 503: Service Unavailable');

        $client->getAllReferences();
    }

    public function testNetworkErrorIsWrapped(): void
    {
        $client = $this->clientWithResponses([
            new ConnectException('Connection timed out', new Request('GET', 'https://api.sandbox.proxypay.co.ao')),
        ]);

        $this->expectException(ProxyPayException::class);
        $this->expectExceptionMessage('Could not reach the ProxyPay API');

        $client->getAllReferences();
    }

    public function testInvalidJsonResponseIsRejected(): void
    {
        $client = $this->clientWithResponses([new Response(200, [], 'not-json')]);

        $this->expectException(ProxyPayException::class);

        $client->getAllReferences();
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidReferences(): array
    {
        return [
            'empty payload' => [[]],
            'missing amount' => [['reference' => ['expiry_date' => '2026-01-01']]],
            'amount without decimals' => [[
                'reference' => ['amount' => '100', 'expiry_date' => '2026-01-01'],
            ]],
            'amount with comma' => [[
                'reference' => ['amount' => '100,00', 'expiry_date' => '2026-01-01'],
            ]],
            'missing expiry date' => [['reference' => ['amount' => '100.00']]],
            'invalid expiry date' => [[
                'reference' => ['amount' => '100.00', 'expiry_date' => '2026-02-31'],
            ]],
            'wrong expiry format' => [[
                'reference' => ['amount' => '100.00', 'expiry_date' => '01/02/2026'],
            ]],
            'custom fields not array' => [[
                'reference' => ['amount' => '100.00', 'expiry_date' => '2026-01-01', 'custom_fields' => 'x'],
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidReferences')]
    public function testInvalidReferencePayloadIsRejected(array $payload): void
    {
        $client = $this->clientWithResponses([]);

        $this->expectException(InvalidArgumentException::class);

        $client->generateReference($payload);
    }

    public function testReferenceParamsValidatesStatus(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ReferenceParams(20, 0, 'unknown');
    }

    public function testReferenceParamsValidatesLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ReferenceParams(0);
    }

    public function testPaymentParamsValidatesRanges(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PaymentParams(101);
    }
}
