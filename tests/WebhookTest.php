<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP\Tests;

use PHPUnit\Framework\TestCase;
use stic\ProxyPayPHP\Webhook;

final class WebhookTest extends TestCase
{
    /**
     * Example published in the ProxyPay Push API documentation.
     */
    private const DOCUMENTED_PAYLOAD = [
        'payment' => [
            'terminal_type' => '01',
            'terminal_transaction_id' => '00123',
            'terminal_location' => 'Luanda',
            'terminal_id' => '00456',
            'reference_number' => '283749832',
            'reference_id' => '8uVigNJ7Jj4hvVMdhQ',
            'id' => '449500352608',
            'entity_id' => '99999',
            'datetime' => '2015-05-10T17:43:10Z',
            'custom_fields' => [
                'invoice' => '2014/0097',
                'customer_name' => 'Acme',
            ],
            'amount' => '5000.00',
        ],
        'meta' => [
            'timestamp' => '1428262214',
            'signature' => '809427D33F649EDB8A7C123D76E5B426C37DFE6B56C9160509CFCAA01C86F844',
        ],
    ];

    private const DOCUMENTED_API_KEY = 'h5a4e6ctej01hn9agh7uggt5n8r29ups';

    public function testComputesDocumentedSignature(): void
    {
        $this->assertSame(
            self::DOCUMENTED_PAYLOAD['meta']['signature'],
            Webhook::sign(self::DOCUMENTED_PAYLOAD['payment'], self::DOCUMENTED_API_KEY, '1428262214')
        );
    }

    public function testValidPayloadIsAccepted(): void
    {
        $this->assertTrue(Webhook::isValid(self::DOCUMENTED_PAYLOAD, self::DOCUMENTED_API_KEY));
    }

    public function testTamperedAmountIsRejected(): void
    {
        $payload = self::DOCUMENTED_PAYLOAD;
        $payload['payment']['amount'] = '500000.00';

        $this->assertFalse(Webhook::isValid($payload, self::DOCUMENTED_API_KEY));
    }

    public function testWrongApiKeyIsRejected(): void
    {
        $this->assertFalse(Webhook::isValid(self::DOCUMENTED_PAYLOAD, 'another-key'));
    }

    public function testMissingMetaIsRejected(): void
    {
        $this->assertFalse(Webhook::isValid(['payment' => []], self::DOCUMENTED_API_KEY));
    }
}
