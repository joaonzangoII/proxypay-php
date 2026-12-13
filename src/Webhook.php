<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP;

/**
 * Validates the HMAC-SHA-256 signature sent by the ProxyPay Push API.
 *
 * @see https://developer.proxypay.co.ao/v1/ (Payment Events - Push API)
 */
final class Webhook
{
    /**
     * Fields appended, in this order, to build the checksum data.
     */
    public const SIGNED_FIELDS = [
        'amount',
        'datetime',
        'entity_id',
        'id',
        'reference_id',
        'reference_number',
        'terminal_id',
        'terminal_location',
        'terminal_transaction_id',
        'terminal_type',
    ];

    /**
     * @param array<string, mixed> $payload Decoded request body with "payment" and "meta" keys.
     */
    public static function isValid(array $payload, string $apiKey): bool
    {
        $payment = $payload['payment'] ?? null;
        $meta = $payload['meta'] ?? null;

        if (!is_array($payment) || !is_array($meta)) {
            return false;
        }

        $timestamp = (string) ($meta['timestamp'] ?? '');
        $signature = strtoupper(trim((string) ($meta['signature'] ?? '')));

        if ($timestamp === '' || $signature === '' || $apiKey === '') {
            return false;
        }

        return hash_equals(self::sign($payment, $apiKey, $timestamp), $signature);
    }

    /**
     * @param array<string, mixed> $payment
     */
    public static function sign(array $payment, string $apiKey, string $timestamp): string
    {
        $checksum = '';

        foreach (self::SIGNED_FIELDS as $field) {
            $checksum .= (string) ($payment[$field] ?? '');
        }

        $customFields = $payment['custom_fields'] ?? [];

        if (is_array($customFields)) {
            ksort($customFields, SORT_STRING);

            foreach ($customFields as $value) {
                $checksum .= is_scalar($value) ? (string) $value : '';
            }
        }

        return strtoupper(hash_hmac('sha256', $timestamp . $checksum, $apiKey));
    }
}
