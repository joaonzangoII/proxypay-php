<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP;

use InvalidArgumentException;

/**
 * Filters accepted by GET /references.
 *
 * @see https://developer.proxypay.co.ao/v1/
 */
final class ReferenceParams
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAID = 'paid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DELETED = 'deleted';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAID,
        self::STATUS_EXPIRED,
        self::STATUS_DELETED,
    ];

    public const DEFAULT_LIMIT = 20;

    public int $limit;

    public int $offset;

    public string $status;

    public string $q;

    public function __construct(
        int $limit = self::DEFAULT_LIMIT,
        int $offset = 0,
        string $status = '',
        string $q = ''
    ) {
        if ($limit < 1) {
            throw new InvalidArgumentException('Limit must be greater than zero, got: ' . $limit);
        }

        if ($offset < 0) {
            throw new InvalidArgumentException('Offset cannot be negative, got: ' . $offset);
        }

        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException(
                'Status must be one of [' . implode(', ', self::STATUSES) . '], got: ' . $status
            );
        }

        $this->limit = $limit;
        $this->offset = $offset;
        $this->status = $status;
        $this->q = $q;
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function fromArray(array $params): self
    {
        return new self(
            (int) ($params['limit'] ?? self::DEFAULT_LIMIT),
            (int) ($params['offset'] ?? 0),
            (string) ($params['status'] ?? ''),
            (string) ($params['q'] ?? '')
        );
    }

    /**
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        $query = [
            'limit' => $this->limit,
            'offset' => $this->offset,
        ];

        if ($this->status !== '') {
            $query['status'] = $this->status;
        }

        if ($this->q !== '') {
            $query['q'] = $this->q;
        }

        return $query;
    }
}
