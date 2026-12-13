# proxypay-php

Cliente PHP para a API da ProxyPay (Multicaixa): criação e consulta de referências de pagamento, recolha e confirmação de eventos de pagamento (Pull API) e validação de assinaturas de webhooks (Push API).

Documentação oficial da API: <https://developer.proxypay.co.ao/v1/>

## Requisitos

- PHP 8.1 ou superior
- ext-json
- cURL ou allow_url_fopen (requerido pelo Guzzle)

## Instalação

```bash
composer require stic/proxypay-php
```

## Configuração

```php
use stic\ProxyPayPHP\ProxyPay;

$proxyPay = new ProxyPay([
    'api_key' => getenv('PROXYPAY_API_KEY'), // obrigatório
    'production' => false,                   // false = sandbox (por omissão)
]);
```

| Chave | Omissão | Descrição |
| --- | --- | --- |
| `api_key` | — | Chave da API (obrigatória). |
| `production` | `false` | `false` usa `api.sandbox.proxypay.co.ao`, `true` usa `api.proxypay.co.ao`. |
| `base_url` | URL acima | Substitui a URL base, útil para testes ou proxies. |
| `certificate` | `res/cacert.pem` | Ficheiro CA usado na verificação TLS. |
| `timeout` | `30` | Timeout das chamadas HTTP, em segundos. |

As chaves antigas `apikey`, `producao` e `host` continuam a ser aceites.

A chave e o certificado devem vir sempre do ambiente ou de um ficheiro de configuração, nunca do código.

## Referências

```php
// Criar referência (amount com duas casas decimais, expiry_date em YYYY-MM-DD)
$response = $proxyPay->generateReference([
    'reference' => [
        'amount' => '25000.00',
        'expiry_date' => '2026-12-31',
        'custom_fields' => ['invoice' => '2026/001'],
    ],
]);
$reference = $response['reference'];

// Listar, filtrar e paginar
$page = $proxyPay->getAllReferences([
    'limit' => 20,
    'offset' => 0,
    'status' => 'paid',   // active | paid | expired | deleted
    'q' => '2026/001',
]);

// Consultar uma referência
$reference = $proxyPay->getReference('8uVigNJ7Jj4hvVMdhQ')['reference'];
```

## Eventos de pagamento (Pull API)

```php
// Buscar até 100 pagamentos não confirmados.
// visibility_timeout reserva os eventos durante N segundos (máx. 3600).
$payments = $proxyPay->fetchNewPayments([
    'limit' => 100,
    'wait' => 10,               // espera até 30 s por novos eventos
    'visibility_timeout' => 300,
])['payments'];

foreach ($payments as $payment) {
    // processar (de forma idempotente) e confirmar
    $proxyPay->acknowledgePayment($payment['id']);
}

// Ou confirmar vários de uma vez
$proxyPay->acknowledgePayments(['449500352608', '449500352609']);
```

## Webhooks (Push API)

```php
use stic\ProxyPayPHP\Webhook;

$payload = json_decode(file_get_contents('php://input'), true);

if (!Webhook::isValid($payload, getenv('PROXYPAY_API_KEY'))) {
    http_response_code(401);
    exit;
}

// responder 200 rapidamente e processar de forma idempotente
http_response_code(200);
```

## Erros

As chamadas lançam exceções em vez de devolver mensagens de erro:

- `stic\ProxyPayPHP\Exception\ConfigurationException` — configuração inválida.
- `stic\ProxyPayPHP\Exception\ApiException` — resposta HTTP 4xx/5xx; use `getStatusCode()` e `getResponseBody()`.
- `stic\ProxyPayPHP\Exception\ProxyPayException` — falhas de rede ou resposta inválida.

```php
try {
    $proxyPay->generateReference($payload);
} catch (ApiException $e) {
    logger()->error('ProxyPay', ['status' => $e->getStatusCode(), 'body' => $e->getResponseBody()]);
}
```

## Desenvolvimento

```bash
composer install
composer test
composer check-style
```

## Licença

MIT. Ver [LICENSE.md](LICENSE.md).
