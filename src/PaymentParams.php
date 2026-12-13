<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP;

use InvalidArgumentException;

/**
 * Options accepted by GET /events/payments.
 *
 * @see https://developer.proxypay.co.ao/v1/
 */
final class PaymentParams
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 100;

    public const MAX_WAIT = 30;

    public const MAX_VISIBILITY_TIMEOUT = 3600;

    public int $limit;

    public int $wait;

    public int $visibilityTimeout;

    public function __construct(
        int $limit = self::DEFAULT_LIMIT,
        int $wait = 0,
        int $visibilityTimeout = 0
    ) {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException(
                'Limit must be between 1 and ' . self::MAX_LIMIT . ', got: ' . $limit
            );
        }

        if ($wait < 0 || $wait > self::MAX_WAIT) {
            throw new InvalidArgumentException(
                'Wait must be between 0 and ' . self::MAX_WAIT . ' seconds, got: ' . $wait
            );
        }

        if ($visibilityTimeout < 0 || $visibilityTimeout > self::MAX_VISIBILITY_TIMEOUT) {
            throw new InvalidArgumentException(
                'Visibility timeout must be between 0 and ' . self::MAX_VISIBILITY_TIMEOUT
                . ' seconds, got: ' . $visibilityTimeout
            );
        }

        $this->limit = $limit;
        $this->wait = $wait;
        $this->visibilityTimeout = $visibilityTimeout;
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function fromArray(array $params): self
    {
        return new self(
            (int) ($params['limit'] ?? $params['n'] ?? self::DEFAULT_LIMIT),
            (int) ($params['wait'] ?? 0),
            (int) ($params['visibility_timeout'] ?? $params['visibilityTimeout'] ?? 0)
        );
    }

    /**
     * @return array<string, int>
     */
    public function toQuery(): array
    {
        $query = [
            'n' => $this->limit,
            'wait' => $this->wait,
        ];

        if ($this->visibilityTimeout > 0) {
            $query['visibility_timeout'] = $this->visibilityTimeout;
        }

        return $query;
    }
}
