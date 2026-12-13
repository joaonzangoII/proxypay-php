<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP\Exception;

use Throwable;

/**
 * Thrown when ProxyPay answers with a non-2xx status code.
 */
final class ApiException extends ProxyPayException
{
    private int $statusCode;

    /** @var array<string, mixed>|string|null */
    private $responseBody;

    /**
     * @param array<string, mixed>|string|null $responseBody Decoded JSON body or raw body.
     */
    public function __construct(int $statusCode, $responseBody = null, ?Throwable $previous = null)
    {
        $this->statusCode = $statusCode;
        $this->responseBody = $responseBody;

        parent::__construct(self::buildMessage($statusCode, $responseBody), $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>|string|null
     */
    public function getResponseBody()
    {
        return $this->responseBody;
    }

    /**
     * @param array<string, mixed>|string|null $body
     */
    private static function buildMessage(int $statusCode, $body): string
    {
        $message = 'ProxyPay API returned HTTP ' . $statusCode;

        if (is_array($body) && $body !== []) {
            $detail = $body['error'] ?? $body['message'] ?? $body;

            return $message . ': ' . (is_string($detail) ? $detail : (string) json_encode($detail));
        }

        if (is_string($body) && trim($body) !== '') {
            return $message . ': ' . trim($body);
        }

        return $message;
    }
}
