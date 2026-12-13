<?php

/**
 * Simple usage example.
 *
 * Run with:
 *   PROXYPAY_API_KEY=your-key PROXYPAY_PRODUCTION=false php demo/index.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use stic\ProxyPayPHP\Exception\ApiException;
use stic\ProxyPayPHP\ProxyPay;

$apiKey = getenv('PROXYPAY_API_KEY');

if ($apiKey === false || $apiKey === '') {
    fwrite(STDERR, "Set the PROXYPAY_API_KEY environment variable first.\n");
    exit(1);
}

$proxyPay = new ProxyPay([
    'api_key' => $apiKey,
    'production' => filter_var(getenv('PROXYPAY_PRODUCTION') ?: 'false', FILTER_VALIDATE_BOOLEAN),
]);

try {
    $reference = $proxyPay->generateReference([
        'reference' => [
            'amount' => getenv('PROXYPAY_AMOUNT') ?: '100.00',
            'expiry_date' => date('Y-m-d', strtotime('+7 days')),
            'custom_fields' => [
                'invoice' => getenv('PROXYPAY_INVOICE') ?: 'DEMO/001',
                'name' => getenv('PROXYPAY_CUSTOMER') ?: 'Cliente Demo',
            ],
        ],
    ]);

    echo "Reference created:\n";
    print_r($reference['reference'] ?? $reference);

    echo "\nPending payments:\n";
    print_r($proxyPay->fetchNewPayments(['limit' => 10])['payments'] ?? []);

    echo "\nReferences (paid):\n";
    print_r($proxyPay->getAllReferences(['status' => 'paid', 'limit' => 10])['references'] ?? []);
} catch (ApiException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(2);
}
