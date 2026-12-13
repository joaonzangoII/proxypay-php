<?php

declare(strict_types=1);

namespace stic\ProxyPayPHP;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use stic\ProxyPayPHP\Exception\ApiException;
use stic\ProxyPayPHP\Exception\ProxyPayException;

/**
 * Client for the ProxyPay (Multicaixa) REST API.
 *
 * @see https://developer.proxypay.co.ao/v1/
 */
final class ProxyPay
{
    private const REFERENCES_PATH = '/references';

    private const PAYMENTS_PATH = '/events/payments';

    private const AMOUNT_PATTERN = '/^\d{1,8}\.\d{2}$/';

    private const EXPIRY_DATE_FORMAT = 'Y-m-d';

    private Config $config;

    private ClientInterface $http;

    /**
     * @param Config|array<string, mixed> $config Configuration object or array
     *        (see Config::fromArray()).
     * @param ClientInterface|null        $httpClient Optional HTTP client, useful for testing.
     */
    public function __construct($config, ?ClientInterface $httpClient = null)
    {
        $this->config = $config instanceof Config ? $config : Config::fromArray((array) $config);

        $this->http = $httpClient ?? new Client([
            'verify' => $this->config->certificate(),
            'timeout' => $this->config->timeout(),
            'http_errors' => false,
        ]);
    }

    public function config(): Config
    {
        return $this->config;
    }

    /**
     * Creates a new payment reference.
     *
     * @param array<string, mixed> $data Either ["reference" => [...]] or the reference fields directly.
     *
     * @return array<string, mixed> Decoded response, e.g. ["reference" => [...]].
     */
    public function generateReference(array $data): array
    {
        $payload = $this->normalizeReferencePayload($data);

        return $this->request('POST', self::REFERENCES_PATH, [], $payload);
    }

    /**
     * Lists references, optionally filtered by status or search term.
     *
     * @param ReferenceParams|array<string, mixed>|null $params
     *
     * @return array<string, mixed> Decoded response with "references" and "meta".
     */
    public function getAllReferences($params = null): array
    {
        return $this->request('GET', self::REFERENCES_PATH, $this->referenceParams($params)->toQuery());
    }

    /**
     * @return array<string, mixed> Decoded response with a "reference" key.
     */
    public function getReference(string $id): array
    {
        return $this->request('GET', self::REFERENCES_PATH . '/' . rawurlencode($this->requireId($id)));
    }

    /**
     * Fetches unacknowledged payment events.
     *
     * @param PaymentParams|array<string, mixed>|null $params
     *
     * @return array<string, mixed> Decoded response with a "payments" key.
     */
    public function fetchNewPayments($params = null): array
    {
        return $this->request('GET', self::PAYMENTS_PATH, $this->paymentParams($params)->toQuery());
    }

    /**
     * Acknowledges a single payment event as processed.
     */
    public function acknowledgePayment(string $id): void
    {
        $this->request('DELETE', self::PAYMENTS_PATH . '/' . rawurlencode($this->requireId($id)));
    }

    /**
     * Acknowledges several payment events as processed.
     *
     * A single id may be passed as a string; the legacy call
     * AcknowledgePayments('id') keeps working because PHP method names are
     * case-insensitive.
     *
     * @param array<int, string>|string $ids
     */
    public function acknowledgePayments($ids): void
    {
        if (is_string($ids)) {
            $this->acknowledgePayment($ids);

            return;
        }

        if (!is_array($ids)) {
            throw new InvalidArgumentException(
                'Payment ids must be a string or an array, got: ' . get_debug_type($ids)
            );
        }

        if ($ids === []) {
            throw new InvalidArgumentException('At least one payment id is required.');
        }

        $ids = array_values(array_map(
            fn ($id): string => $this->requireId((string) $id),
            $ids
        ));

        $this->request('DELETE', self::PAYMENTS_PATH, [], ['ids' => $ids]);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $options = [
            'headers' => $this->createHeaders(),
            'http_errors' => false,
        ];

        if ($query !== []) {
            $options['query'] = $query;
        }

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $this->http->request($method, $this->config->baseUrl() . $path, $options);
        } catch (GuzzleException $exception) {
            throw new ProxyPayException(
                'Could not reach the ProxyPay API: ' . $exception->getMessage(),
                0,
                $exception
            );
        }

        return $this->decodeResponse($response);
    }

    /**
     * @return array<string, string>
     */
    private function createHeaders(): array
    {
        return [
            'Authorization' => $this->config->authorizationHeader(),
            'Accept' => Config::ACCEPT_HEADER,
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $contents = (string) $response->getBody();

        if ($status >= 400) {
            throw new ApiException($status, $this->decodeBody($contents));
        }

        if ($status === 204 || trim($contents) === '') {
            return [];
        }

        $decoded = json_decode($contents, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new ProxyPayException(
                'Invalid JSON received from ProxyPay: ' . json_last_error_msg()
            );
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>|string
     */
    private function decodeBody(string $contents)
    {
        if (trim($contents) === '') {
            return '';
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : $contents;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function normalizeReferencePayload(array $data): array
    {
        $reference = isset($data['reference']) && is_array($data['reference'])
            ? $data['reference']
            : $data;

        if ($reference === []) {
            throw new InvalidArgumentException('Reference data cannot be empty.');
        }

        if (!isset($reference['amount'])) {
            throw new InvalidArgumentException('Reference "amount" is required.');
        }

        $amount = (string) $reference['amount'];

        if (!preg_match(self::AMOUNT_PATTERN, $amount)) {
            throw new InvalidArgumentException(
                'Amount must be a string with units and two decimals (e.g. "25000.00"), got: ' . $amount
            );
        }

        if (!isset($reference['expiry_date'])) {
            throw new InvalidArgumentException('Reference "expiry_date" is required.');
        }

        $expiryDate = (string) $reference['expiry_date'];
        $date = \DateTimeImmutable::createFromFormat('!' . self::EXPIRY_DATE_FORMAT, $expiryDate);

        if ($date === false || $date->format(self::EXPIRY_DATE_FORMAT) !== $expiryDate) {
            throw new InvalidArgumentException(
                'Expiry date must use the YYYY-MM-DD format, got: ' . $expiryDate
            );
        }

        if (isset($reference['custom_fields'])) {
            if (!is_array($reference['custom_fields'])) {
                throw new InvalidArgumentException('"custom_fields" must be an array of strings.');
            }

            foreach ($reference['custom_fields'] as $key => $value) {
                if (!is_scalar($value) && $value !== null) {
                    throw new InvalidArgumentException(
                        'Custom field "' . $key . '" must be a string.'
                    );
                }

                $reference['custom_fields'][$key] = (string) $value;
            }
        }

        $reference['amount'] = $amount;
        $reference['expiry_date'] = $expiryDate;

        return ['reference' => $reference];
    }

    /**
     * @param ReferenceParams|array<string, mixed>|null $params
     */
    private function referenceParams($params): ReferenceParams
    {
        if ($params instanceof ReferenceParams) {
            return $params;
        }

        if ($params === null) {
            return new ReferenceParams();
        }

        return ReferenceParams::fromArray($this->toAssoc($params));
    }

    /**
     * @param PaymentParams|array<string, mixed>|null $params
     */
    private function paymentParams($params): PaymentParams
    {
        if ($params instanceof PaymentParams) {
            return $params;
        }

        if ($params === null) {
            return new PaymentParams();
        }

        return PaymentParams::fromArray($this->toAssoc($params));
    }

    /**
     * Converts a positional array (legacy style) into an associative one.
     *
     * @param mixed $params
     *
     * @return array<string, mixed>
     */
    private function toAssoc($params): array
    {
        if (!is_array($params)) {
            throw new InvalidArgumentException(
                'Parameters must be an array or a params object, got: ' . get_debug_type($params)
            );
        }

        if ($params === [] || array_keys($params) !== range(0, count($params) - 1)) {
            return $params;
        }

        $names = ['limit', 'offset', 'status', 'q'];

        return array_combine(array_slice($names, 0, count($params)), array_values($params));
    }

    private function requireId(string $id): string
    {
        $id = trim($id);

        if ($id === '') {
            throw new InvalidArgumentException('Identifier cannot be empty.');
        }

        return $id;
    }
}
