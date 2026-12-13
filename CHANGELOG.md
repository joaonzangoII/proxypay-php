# Changelog

Todas as alterações relevantes são registadas neste ficheiro. O formato segue [Keep a Changelog](https://keepachangelog.com/pt-PT/1.1.0/) e o projeto adere a [Semantic Versioning](https://semver.org/lang/pt-PT/).

## [Unreleased]

## [2.0.0] - 2026-12-13

### Alterações incompatíveis

- PHP 8.1+ e Guzzle 7 (antes: PHP 7.2+ e Guzzle 6).
- Os métodos devolvem o JSON já descodificado (arrays) em vez de strings cruas; respostas `204 No Content` devolvem um array vazio.
- Falhas passam a lançar exceções (`ProxyPayException`, `ApiException`, `ConfigurationException`) em vez de devolver a mensagem de erro como string.
- `PaymentParams` deixa de aceitar `offset` (não suportado pela API) e passa a aceitar `limit` (1–100), `wait` (0–30) e `visibility_timeout` (0–3600).

### Correções

- `ReferenceParams` aplicava o `offset` ao `status`, pelo que o filtro por estado nunca era enviado.
- O certificado personalizado era ignorado: o certificado incluído no pacote era sempre usado.
- `FetchNewPayments` enviava um parâmetro `offset` inexistente em vez de `n`, `wait` e `visibility_timeout`.
- A mensagem de erro do `offset` mostrava o valor do `limit`.
- O demo falhava porque chamava `then()` sobre uma string.

### Adicionado

- `Webhook::isValid()` para validar a assinatura HMAC-SHA-256 da Push API.
- Validação do payload de `generateReference()` (montante com duas casas decimais, data `YYYY-MM-DD`, `custom_fields` com valores string).
- Validação de `limit`, `offset`, `status`, `wait` e `visibility_timeout`.
- Configuração por objeto (`Config`) ou array, com `base_url` e `timeout` configuráveis e certificado por omissão.
- Injeção de um `ClientInterface` para testes.
- Testes unitários com PHPUnit 10 (39 testes) e verificação de estilo PSR-12.
- GitHub Actions para testar PHP 8.1 a 8.4.

### Removido

- Dependências `doetech/diedump` e `orchestra/testbench`.
- Campo `version` do `composer.json` (a versão deve vir das tags Git).
