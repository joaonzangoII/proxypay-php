<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\RequestInterface;
use stic\ProxyPayPHP\ProxyPay;

abstract class TestCase extends BaseTestCase
{
    /** @var array<int, array<string, mixed>> */
    protected array $history = [];

    /**
     * Builds a client backed by a mock handler.
     *
     * @param array<int, Response|\Throwable> $responses
     * @param array<string, mixed> $config
     */
    protected function clientWithResponses(array $responses, array $config = []): ProxyPay
    {
        $this->history = [];
        $handler = HandlerStack::create(new MockHandler($responses));
        $handler->push(Middleware::history($this->history));

        $httpClient = new Client(['handler' => $handler]);

        return new ProxyPay(array_merge(['api_key' => 'test-key'], $config), $httpClient);
    }

    /**
     * @return array<int, RequestInterface>
     */
    protected function requests(): array
    {
        return array_map(static fn (array $entry): RequestInterface => $entry['request'], $this->history);
    }

    protected function lastRequest(): RequestInterface
    {
        $requests = $this->requests();

        return end($requests);
    }
}
