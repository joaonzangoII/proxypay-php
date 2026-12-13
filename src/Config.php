<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP;

use stic\ProxyPayPHP\Exception\ConfigurationException;

/**
 * Immutable client configuration.
 */
final class Config
{
    public const SANDBOX_URL = 'https://api.sandbox.proxypay.co.ao';

    public const PRODUCTION_URL = 'https://api.proxypay.co.ao';

    public const ACCEPT_HEADER = 'application/vnd.proxypay.v1+json';

    public const DEFAULT_TIMEOUT = 30.0;

    private string $apiKey;

    private string $baseUrl;

    private string $certificate;

    private float $timeout;

    public function __construct(
        string $apiKey,
        bool $production = false,
        ?string $certificate = null,
        ?string $baseUrl = null,
        float $timeout = self::DEFAULT_TIMEOUT
    ) {
        if (trim($apiKey) === '') {
            throw new ConfigurationException('An API key is required.');
        }

        if ($timeout <= 0) {
            throw new ConfigurationException('Timeout must be greater than zero.');
        }

        $certificate = $certificate ?? self::defaultCertificatePath();

        if (!is_file($certificate) || !is_readable($certificate)) {
            throw new ConfigurationException('Certificate file is not readable: ' . $certificate);
        }

        $this->apiKey = trim($apiKey);
        $this->baseUrl = rtrim($baseUrl ?? ($production ? self::PRODUCTION_URL : self::SANDBOX_URL), '/');
        $this->certificate = $certificate;
        $this->timeout = $timeout;
    }

    /**
     * Builds the configuration from an array, accepting both the legacy keys
     * ("apikey", "producao", "host") and the current ones.
     *
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            (string) ($config['api_key'] ?? $config['apikey'] ?? ''),
            (bool) ($config['production'] ?? $config['producao'] ?? false),
            isset($config['certificate']) ? (string) $config['certificate'] : null,
            isset($config['base_url']) ? (string) $config['base_url']
                : (isset($config['host']) ? (string) $config['host'] : null),
            (float) ($config['timeout'] ?? self::DEFAULT_TIMEOUT)
        );
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function certificate(): string
    {
        return $this->certificate;
    }

    public function timeout(): float
    {
        return $this->timeout;
    }

    public function authorizationHeader(): string
    {
        return 'Basic ' . base64_encode('api:' . $this->apiKey);
    }

    public static function defaultCertificatePath(): string
    {
        return dirname(__DIR__) . '/res/cacert.pem';
    }
}
