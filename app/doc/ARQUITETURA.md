# Arquitetura — app/

> Documento técnico. O planejamento humano está em `../../docs/PLANEJAMENTO.md`.
> Este documento reflete os requisitos dele; divergências são resolvidas lá
> primeiro.

## Stack

- PHP 8.4 no Apache com **`mod_php`** (imagem `php:8.4-apache`), PostgreSQL 16.
  Decidido a partir do rascunho `academia` (que usa `.htaccess` + `getenv()` +
  `$_SERVER['HTTPS']`): FPM/nginx exigiria adaptar sessão, env e rewrite.
  Detalhes do container em `../../container/README.md`.
- Acesso ao banco: PDO + prepared statements. Sem ORM por enquanto.
- Configuração: variáveis de ambiente apenas (`.env` na raiz do repo, fora do
  versionamento). O código usa `getenv()` — **nenhum loader de `.env`** foi
  adotado do rascunho (lá o `.env` estava vazio e as variáveis vinham do
  ambiente do Apache/host). O container deve injetar as variáveis no processo
  (ver `../../container/README.md`); nomes deste projeto prevalecem sobre os
  do rascunho: `DB_PASSWORD` (não `DB_PASS`) e `APP_ENV` (não `AMBIENTE`).
- **Mobile-first:** o CSS base é para tela pequena; telas maiores são
  ampliação. Ver `../../docs/PLANEJAMENTO.md` item 1. O rascunho usava
  breakpoints Bootstrap `col-md-*`/`col-lg-*` — **não copiar isso como base**;
  a grade deve nascer mobile-first.
- Dependências externas: Composer apenas como gerenciador. O rascunho tinha
  `phpmailer`/`mailgun-php` no `composer.json` mas sem uso no código da app —
  **não adotados**. E-mail é via **Resend, por API HTTPS** (decidido em
  2026-12-28, ver "Autenticação"): chamadas REST com a extensão `curl`, sem
  SDK e sem SMTP por enquanto. OAuth Google também por HTTPS/`curl`. Se surgir
  a primeira dependência Composer de fato, aí sim fixar `composer.json` e
  instalar no build do container. `vendor/` não é versionado.

## Estrutura adotada (a partir do rascunho `academia`)

Padrão observado no rascunho e adotado aqui, com as adaptações marcadas:

```
app/
  public/                 # DocumentRoot do Apache — único ponto de entrada web
    index.php             # front controller: carrega Bootstrap, registra
                          # rotas e faz dispatch (método + caminho)
    .htaccess             # rewrite de tudo (exceto arquivo/dir existente)
                          # para index.php — exige mod_rewrite + AllowOverride All
    js/App.js             # único JS da app (ver "Front-end")
    css/  img/
  app/
    Bootstrap.php         # display_errors se APP_ENV=dev; sessão; autoload
    autoload.php           # spl_autoload_register: namespace -> caminho do arquivo
                           # (sem autoload PSR-4 do Composer)
    Core/                 # Router, View, Database (PDO singleton)
    Controllers/          # finos: recebem $_POST/$_GET, chamam Service, renderizam View
    Services/             # regra de negócio + validação; retornam
                          # ['success' => bool, 'errors' => campo=>msg, 'old' => dados]
    Repositories/         # PDO com prepared statements (named params)
    Views/                # páginas completas (HTML inteiro) + partials + components
      <modulo>/           # ex.: home/mainpage.php
      <modulo>/partials/  # fragmentos incluídos por View::partial()
      components/         # ex.: form/input.php, form/button.php, form/csrf.php
    doc/                  # esta documentação
```

Não adotado do rascunho: a pasta `geral/` com funções que montam HTML por
concatenação de strings (`geral.php`, `telabase.php`, `Views/login/login.php`)
— substituída por `Views` + `components`. A configuração de sessão do rascunho
(`geral/session_check.php`) é adotada em conceito (cookie `httponly`,
`SameSite`, `secure` só em HTTPS, CSRF na sessão), mas deve viver no
`Bootstrap`/config, não numa pasta `geral/`. Também não copiar
`public/info.php` (`phpinfo()`) para o DocumentRoot.

### Fluxo de requisição

1. `public/index.php` → `Bootstrap.php` → sessão iniciada e CSRF gerado
   **antes** de qualquer saída.
2. Rotas registradas explicitamente em `index.php` como
   `$router->get|post('/caminho', [Controller::class, 'metodo'])` e despachadas
   por método + caminho exato (sem parâmetros de rota, sem 404 — em falta,
   nada é executado). **Lacuna a corrigir:** responder 404/405 e restringir
   rotas por autenticação (middleware/guard), ausentes no rascunho.
3. Controller instancia o Service, passa os dados brutos e, se houver erro,
   renderiza a view com `errors` + `old`; se sucesso, renderiza a view de
   sucesso. `View::render()` faz `extract($data)` + `require` (eco, não
   retorno — o `return` no Controller do rascunho é ineficaz).
4. `View::component()` usa buffer de saída e **retorna** a string do
   componente; `View::partial()` inclui o fragmento. Componentes recebem
   parâmetros por array e devem escapar saída (`form/input.php` escapa;
   `form/button.php` do rascunho **não escapa** — corrigir ao adotar).

### Front-end: `public/js/App.js` (delegação por `data-*`)

Um único arquivo `App`, objeto com `init()` que registra **uma vez** listeners
delegados no `document` — sem `on*` inline nos elementos:

| Evento | Handler | Contrato |
|---|---|---|
| `click` | `handleArea` | botão com `data-action` + `data-group` alterna áreas: esconde todos os `div[data-group=X]` e mostra o `[data-group=X][data-area=action]` (classe `.display_hidden`) |
| `input` / `blur` (capture) | `handleTyping` → `handleBlur` | campo com `data-validityrule` é despachado para o mapa `validators[regra]`; erro exibido em elemento `<id>Error`, com mensagem de `data-errormessage` |
| `submit` | `handleSubmit` | `preventDefault()`; form com `data-form` é despachado para `submitHandlers[formType](form, formArea)`, onde `formArea` é `div_<formType>` |

- Validação client-side é apenas UX: `required`/`minlength`/`maxlength` do
  navegador cobrem o básico; o JS trata o que o navegador não cobre
  (ex.: complexidade de senha, confirmação). **O Service valida de novo no
  servidor** — nunca confiar no JS.
- Submit AJAX: o handler revalida, faz `fetch(form.action, {method: 'POST',
  body: new FormData(form)})` e substitui `formArea.innerHTML` pelo HTML
  retornado pelo servidor (fragmento, não JSON). Lacunas a corrigir: checar
  `response.ok`, tratar erro de rede, e unificar o helper `fetch` — o rascunho
  tinha `geral.js` (`ajaxLoad` com `AbortController`/timeout e retorno
  JSON/texto) **não usado** pelo `App.js`, que duplicava um `fetch` cru.
  Adotar um único helper e descartar `geral.js`/`login.js` (legado, com
  funções globais e `oninput` inline).
- CSS/JS são servidos por caminhos relativos a `public/` (`css/...`, `js/App.js`);
  o cache-buster `?version=...` do rascunho deve virar algo determinístico
  (ex.: hash do arquivo), não data/hora por requisição.

### Sessão, CSRF e autenticação

- Sessão iniciada no `Bootstrap`, cookie `lifetime` até fechar o navegador,
  `httponly`, `SameSite=Strict`, `secure` somente em HTTPS; em `PROD` sem
  HTTPS o rascunho aborta — manter a exigência, mas o container de dev roda
  em HTTP (`localhost:8082`), logo `APP_ENV=dev` (nunca `prod` no dev).
- CSRF: token `bin2hex(random_bytes(32))` na sessão, emitido pelo componente
  `form/csrf.php` e por `<meta name="csrf">`. **Lacuna crítica:** o rascunho
  nunca validava o token no Controller/Service — validar em todo POST antes
  de processar, e regenerar o id de sessão no login (no rascunho estava
  comentado).

## Schema inicial (proposta — a confirmar)

Proposta alinhada aos requisitos do planejamento (itens 2, 3.1, 4.2, 5, 6, 7).
Nada aqui é definitivo: confirmar antes de criar migrations.

```sql
-- usuarios: id, email (único), senha_hash (NULL p/ conta só Google),
--          google_subject (único, NULL), email_confirmado_em, criado_em
-- tokens_verificacao: id, usuario_id (FK), tipo ('confirmacao' | 'reset_senha'),
--          token_hash, expira_em, usado_em
--   (token em texto claro NUNCA é guardado; só o hash)

-- categorias: id, usuario_id (FK), nome, parent_id (FK p/ si mesma, NULL = principal),
--             tipo ('receita' | 'despesa')  -- pendente: só na principal ou em todo nível?
--             (2 níveis: principal -> subcategoria; ver planejamento item 5)

-- contas: id, usuario_id (FK), apelido/nome, saldo_cents,
--         atualizado_em  -- pendente: saldo guardado vs. calculado p/ lançamentos

-- cartoes: id, usuario_id (FK), apelido (único por usuário), bandeira,
--          dia_fechamento (1-31), dia_vencimento (1-31)
--          -- pendente: confirmar que são dias do mês e limites de 30/31 dias

-- lancamentos: id, usuario_id (FK), data, descricao,
--             valor_cents (inteiro SIGNED: > 0 receita, < 0 despesa; sem campo de tipo),
--             categoria_id (FK, NULL = sem categoria; ver planejamento item 7),
--             conta_id (FK, NULL), cartao_id (FK, NULL),
--             criado_em, atualizado_em
-- parcelas_previstas: id, lancamento_id (FK), numero_parcela, fatura_ano_mes,
--             vencimento_previsto, valor_cents
--   (previsão de faturas do item 4.2; regra de fechamento e parcelas
--    definidas no planejamento — confirmar se compra é lançamento realizado
--    ou só previsão até o pagamento da fatura)
-- recorrencias: a definir (identificação por x meses, item 4.1)
```

> **Referência do rascunho:** `academia/docs/sqls/001_users.sql` separa
> identidade (`users`) de credenciais (`user_auth_providers`, com
> `provider` em `local`/`google`/`facebook` e `password_hash` só para
> `local`) e usa `user_tokens` (`token_hash`, `purpose` em
> `email_verification`/`password_reset`, `expires_at`, `used_at`) — modelo
> bom para autenticação por e-mail/senha + Google. A proposta acima, com
> `senha_hash`/`google_subject` direto em `usuarios`, é mais simples, mas
> menos extensível. **Decidir** entre as duas antes de criar a migration
> inicial. Não copiar o `UserRepository` do rascunho sem revisar: ele grava
> `users (name, email, password)`, colunas que o SQL `001_users.sql` não
> tem (e `findByEmailOrUsername` ignora o username) — rascunho inconsistente
> entre Repository e schema.

Decisões já assumidas (confirmar no planejamento):

- Valores em **centavos (inteiro, com sinal)** para evitar erro de ponto
  flutuante; receita = positivo, despesa = negativo.
- Datas como `date` no banco; dias de fechamento/vencimento de cartão como
  inteiro 1–31 (a confirmar).
- `categoria_id` é **opcional** (`NULL`) — o lançamento pode ser criado
  sem categoria e completado depois.
- Toda tabela de dados pertence a um `usuario_id`: dados isolados por
  usuário autenticado.

## Autenticação (a implementar)

- **E-mail/senha:** cadastro com confirmação de e-mail e reset de senha por
  e-mail (tokens de uso único, com hash e expiração). Envio por **Resend, via
  API HTTPS** (decidido em 2026-12-28: conta criada e teste de API ok; domínio
  de envio `lsoares.dev.br` configurado na Resend/Cloudflare — sem credencial
  neste documento). Só via variáveis de ambiente: `RESEND_API_KEY`,
  `RESEND_FROM` (endereço no domínio verificado) e `RESEND_FROM_NAME` — sem
  SMTP (`SMTP_*` removido do `.env.example`). Em dev a API envia e-mail real,
  então testes só com endereço próprio.
- **Google:** OAuth 2.0 com Client ID/Secret só em variáveis de ambiente
  (`GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`), redirect URI
  derivada de `APP_URL` + caminho de callback definido na aplicação.
  Escopos mínimos: `openid`, `email`, `profile`. Passos no Google Cloud
  Console e o comportamento em `localhost` estão no planejamento, item 2.1.

## Convenções

- Nomes em português no domínio (lancamento, categoria); SQL em português também.
- Erros de banco não expõem detalhes ao usuário; log local apenas.
- Nenhuma credencial no código — conexão montada a partir de `DB_*` do ambiente,
  credenciais OAuth e `RESEND_*` também só via ambiente.

## Implicações para o container (próximo passo)

O padrão acima fixa decisões que o `container/` precisa respeitar (detalhe em
`../../container/README.md`):

- **Apache `mod_php` + `mod_rewrite`**, DocumentRoot em `app/public` —
  qualquer outro setup (FPM/nginx) exige reescrever `.htaccess`, sessão e
  `getenv()` (variáveis do processo vs. do PHP-FPM).
- **Extensões PHP:** `pdo_pgsql` (obrigatória), `openssl` (CSRF/tokens) e
  `curl` (OAuth Google / API Resend de e-mail). `checkdnsrr()` na
  validação de e-mail depende de DNS resolvendo no container.
- **Env injetado no processo:** sem loader de `.env`, o compose deve passar
  as variáveis ao serviço web (`env_file`/`environment` a partir do `.env` da
  raiz) — nunca embutir valores no `Dockerfile`/imagem.
- **Sessão:** `session.save_path` gravável por `www-data`; em HTTP de dev o
  cookie não é `secure` (e `APP_ENV` deve ser `dev`); em produção, HTTPS é
  obrigatório ou o app deve barrar (ver acima).
- **Composer:** se houver dependências, instalar no build (`vendor/` fora do
  versionamento) e montar o código via volume sem sobrescrever `vendor/`.
- **Migrations:** SQL manual versionado aplicado manualmente contra o
  serviço `db` (sem auto-migrate na subida do container, por enquanto).
- **E-mail:** Resend via API HTTPS (decidido em 2026-12-28) — sem SMTP,
  sem coletor local (ex.: Mailpit) e sem Mailgun/PHPMailer do rascunho.
  O container de dev usa a mesma API de produção: envia e-mail real, por isso
  `RESEND_*` só com valores locais e testes de envio só para o próprio
  endereço. `curl` é a extensão necessária para a API Resend (e para o
  OAuth Google).

## Pendente

- [ ] Confirmar schema e tipos exatos (especialmente: saldo de conta
      guardado vs. calculado, parcelas/faturas, recorrências, tipo em
      categorias; e `usuarios` simples vs. `user_auth_providers` do rascunho).
- [ ] Definir autenticação (sessão) e como proteger as rotas; corrigir as
      lacunas do rascunho: validação de CSRF, 404/405, regeneração de sessão
      no login, `View::render` de views inexistentes (`user/register`,
      `user/register_success`).
- [ ] Definir como rodar migrations (script SQL manual vs. ferramenta) —
      começar com SQL manual versionado em `app/doc/`.
