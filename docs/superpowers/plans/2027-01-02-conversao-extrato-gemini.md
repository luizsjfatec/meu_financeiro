# Conversão de Extrato PDF via Gemini (Vertex AI) — Implementation Plan

> **Status (02/01/2027): IMPLEMENTADO.** Tasks 1–5 concluídas, suíte completa verde (147 testes, 726 assertions). Nenhum commit/push — aguardando pedido do usuário.

**Goal:** Importar extratos `.pdf` enviando o arquivo ao Gemini no Vertex AI e importando o resultado pela mesma pipeline de validação/deduplicação já existente, sem Node.js e sem trocar o fluxo dos demais formatos.

**Architecture:** PHP 8.4, REST `generateContent` no Vertex AI com OAuth2 (conta de serviço, JWT RS256 → `access_token`, header `Authorization: Bearer`), endpoint global `https://aiplatform.googleapis.com/v1/projects/{project}/locations/global/publishers/google/models/{modelo}:generateContent`, arquivo em base64 (`inlineData`) e resposta JSON estruturada (`responseMimeType: application/json`, `temperature: 0`). Um novo serviço converte e normaliza para o mesmo array que `ExtratoParser::parse()` devolve; `ImportacaoExtratoService::importar()` só muda o ponto de obtenção desse array — transação, deduplicação canônica, conferência de saldos e gravação em `importacoes_extrato` ficam intactos. Sem credencial configurada, PDF cai no parser local atual. **XLS binário (BIFF) continua recusado** — a API não aceita nenhum mimeType para o formato.

**Tech Stack:** PHP 8.4 (container Apache), `curl`, JSON, PostgreSQL/PDO, PHPUnit 11. Modelo padrão `gemini-3.5-flash-lite` (configurável via `GEMINI_MODEL`).

**Spec:** Pedido do usuário em 02/01/2027 (avaliação + PHP vs Node + formato de retorno + `.env.example`); decisões de arquitetura vigentes em `app/doc/ARQUITETURA.md` (seção "Contas e importação de extratos") e `app/AGENTS.md`.

## Global Constraints

- Nenhum segredo em código, docs, commits ou logs. Credencial só via `GOOGLE_APPLICATION_CREDENTIALS` (JSON em `secrets/`, gitignored); `GEMINI_MODEL` via env. Testes nunca fazem chamada ao vivo (transporte fake).
- Segredo nunca é lido por agente para validação: os spikes usaram a credencial já configurada pelo usuário no `.env` local, imprimindo só HTTP status/finishReason/contagem/datas/saldos.
- Arquivo enviado ao Gemini sai da máquina: só PDF, só quando configurado.
- Saída do modelo é entrada não confiável: nunca gravar movimento sem normalizar data/valor e conferir saldos; divergência cancela a importação (mesma regra de `ExtratoParser::concluir()`).
- Valores sempre em centavos (`int`, sinalizado: débito negativo); datas normalizadas para `Y-m-d` via `ExtratoParser::parseData()`; proibido `float` para valor.
- Formatos CSV/TXT/OFX/XLSX não mudam de caminho; PDF sem credencial mantém o parser local.
- Validação no container Docker (`php -l`, PHPUnit, `curl` na página) antes de qualquer "pronto". Commits em português, um tema por commit, só com pedido explícito.

## Decisões registradas (avaliação inicial, 02/01/2027)

- **PHP, não Node.js.** O container já tem PHP 8.4 + `curl` e dois serviços REST (`Mailer`, `GoogleAuthService`) no mesmo padrão; Node exigiria segundo runtime/serviço no container só para chamar a mesma REST. Familiaridade com Vertex+Node não muda isso.
- **JSON estruturado, não CSV nem OFX.** CSV reintroduz parsing de delimitador/decimal e perde o flag "saldo informado"; OFX exige gerar cabeçalho/TRNUID e ainda passa pelo `parseOfx`. O contrato interno já existe; o Gemini deve devolver exatamente ele.
- **Modelo não é fonte de verdade, a conferência de saldos é.** A saída é normalizada e conferida antes de qualquer gravação.

## O que o spike descobriu (Task 1 — concluída)

- **Developer API com `api_key` (AI Studio):** HTTP 403 (`PERMISSION_DENIED`, "Requests to this API are blocked") em PDF, XLS e texto mínimo, mesmo após habilitar a API Keys API. A chave `AQ…` (53 chars, formato novo do AI Studio) não dá acesso à Developer API.
- **Vertex com `api_key`:** HTTP 404 em todos os modelos/regiões — a chave não concede acesso aos modelos publisher.
- **Vertex com conta de serviço (OAuth2):** token OK só com o URN `urn:ietf:params:oauth:grant-type:jwt-bearer` (não `2.0:jwt-bearer`); com token válido, `GET .../locations/us-central1` → 200, mas todos os modelos → 404 até o papel `roles/aiplatform.user` ser concedido no nível do projeto.
- **Resultado final:** `gemini-3.5-flash-lite` (e `gemini-3.8-flash`) respondem 200 no host global `aiplatform.googleapis.com` + path `/locations/global/`, com `contents[].role = 'user'`. `gemini-2.5-flash` está descontinuado (404). PDF real: HTTP 200, 66 lançamentos extraídos. **XLS binário BIFF: HTTP 400 para `application/vnd.ms-excel` e `application/octet-stream`** — nenhum mimeType funciona.

---

### Task 1: Spike ao vivo — gate de viabilidade ✅

**Resultado:** PDF aceito (HTTP 200, JSON parseável); XLS recusado (HTTP 400, mime não suportado). Recurso só-PDF. Scripts descartáveis em `/tmp/opencode/` (nunca versionados), credencial copiada para `/tmp/cred.json` no container e removida após cada execução.

### Task 2: Cliente Gemini em PHP ✅

**Files:**
- Create: `app/app/Services/GeminiExtratoService.php`
- Test: `app/tests/Unit/GeminiExtratoServiceTest.php` (7 testes, transporte fake)

**Interfaces:**
- Consumes: `getenv('GOOGLE_APPLICATION_CREDENTIALS')`, `getenv('GEMINI_MODEL')` (default `gemini-3.5-flash-lite`); transportes HTTP injetáveis (`$gerar`, `$obterToken` callables), default `curl` com timeout 60s.
- Produces: `public static function isConfigured(): bool`; `public function converter(string $conteudo, string $mime): array` devolvendo o mesmo formato de `ExtratoParser::parse()`, ou lançando `InvalidArgumentException` em qualquer falha. Token OAuth2 cacheado (`expires_in - 60s`).

### Task 3: Reutilizar a conferência de saldos do parser ✅

**Files:**
- Modify: `app/app/Services/ExtratoParser.php` — `finalizar()` agora delega a novo `public static function concluir(array $resultado): array` (corpo idêntico). Nenhum outro método tocado.

### Task 4: Ligar PDF ao Gemini dentro da importação ✅

**Files:**
- Modify: `app/app/Services/ImportacaoExtratoService.php` — construtor aceita `?GeminiExtratoService $gemini = null`; em `importar()`, PDF (magic `%PDF`) com `GeminiExtratoService::isConfigured()` vai ao Gemini, senão parser local. `dados_json` ganha `fonte` (`gemini`|`parser`) e `modelo`. `EXTENSOES` inalterada (sem xls).
- Test: `app/tests/Integration/ImportacaoExtratoServiceTest.php` (12 testes, incl. 2 novos de integração).

### Task 5: Limite de upload, documentação e validação manual ao vivo ✅

**Files:**
- Modify: `container/php/99-session.ini` (`upload_max_filesize = 11M`, `post_max_size = 12M`); `.env.example` (`GOOGLE_APPLICATION_CREDENTIALS` + `GEMINI_MODEL=gemini-3.5-flash-lite`); `app/doc/ARQUITETURA.md`; `docs/PLANEJAMENTO.md`; docblock de `ExtratoParser`.

**Validação:** `php -l` OK nos arquivos alterados; suíte completa verde (147 testes, 726 assertions). Validação manual ao vivo com PDF real de `secrets/` via `GeminiExtratoService::converter()` no container (só metadados impressos).
