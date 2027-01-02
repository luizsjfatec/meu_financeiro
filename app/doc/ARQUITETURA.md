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
    css/  img/            # logotipos, favicons e ícone do Google (google-g.svg)
    site.webmanifest      # manifest PWA (ícones android-chrome 192/512;
                          # favicon e apple-touch-icon no partial layout/head)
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
   por método + caminho exato (sem parâmetros de rota). O `Router` responde
   **404/405** e as rotas protegidas usam o guard `Auth::requireAuth()`.
3. Controller instancia o Service, passa os dados brutos e, se houver erro,
   renderiza a view com `errors` + `old`; se sucesso, renderiza a view de
   sucesso. `View::render()` faz `extract($data)` + `require` (eco, não
   retorno — o `return` no Controller do rascunho é ineficaz).
4. `View::component()` usa buffer de saída e **retorna** a string do
   componente; `View::partial()` inclui o fragmento. Componentes recebem
   parâmetros por array e escapam a saída com `e()` (ex.: `form/input.php`,
   `form/button.php`, `google_button.php` — ícone oficial do "G" + texto).

### Front-end: `public/js/App.js` (delegação por `data-*`)

Um único arquivo `App`, objeto com `init()` que registra **uma vez** listeners
delegados no `document` — sem `on*` inline nos elementos:

| Evento | Handler | Contrato |
|---|---|---|
| `click` | `handleArea` | botão com `data-action` + `data-group` alterna áreas: esconde todos os `div[data-group=X]` e mostra o `[data-group=X][data-area=action]` (classe `.display_hidden`) |
| `input` / `blur` (capture) | `handleTyping` → `handleBlur` | campo com `data-validityrule` é despachado para o mapa `validators[regra]`; erro exibido em elemento `<id>Error`, com mensagem de `data-errormessage` |
| `submit` | `handleSubmit` | `preventDefault()`; form com `data-form` é despachado para `submitHandlers[formType](form, formArea)`, onde `formArea` é `div_<formType>` |

- **Navegação da home** (implementada em 29/12/2026, em
  `Views/home/index.php` + `App.initNavigation()`): barra superior só com
  hambúrguer, ícone e saudação. O drawer mobile e os submenus desktop
  (`Lançamentos`, `Cadastro`, `Relatórios`) são alternados por
  `data-action="toggle-mobile-menu"` / `"toggle-desktop-submenu"` /
  `"close-mobile-menu"`, fechando por clique fora e `Escape`. O CSS usa
  `min-width: 48rem` para o menu desktop, mas `checkDesktopNavFit()`
  mede a largura intrínseca da saudação + dos 6 itens (clonando fora da
  tela, pois o `flex` truncaria a saudação) e aplica
  `.topbar--mobile-forced` quando não couberem — inclusive com zoom
  (`resize`/`ResizeObserver`/`document.fonts.ready`). Itens fake usam
  `data-action="em-breve"`; só Meus Dados (`/meus-dados`) e Sair
  (POST `/sair` com CSRF, formulário em cada menu) são reais.
- Validação client-side é apenas UX: `required`/`minlength`/`maxlength` do
  navegador cobrem o básico; o JS trata o que o navegador não cobre
  (ex.: complexidade de senha, confirmação). **O Service valida de novo no
  servidor** — nunca confiar no JS.
- **Todo POST de formulário deve ser barrado pelo JavaScript** se não
  passar pela validação JS dos campos obrigatórios (`data-validityrule`
  no `submit` do `App.js`): campo obrigatório vazio (`validityrule="required"`)
  ou regra específica não atendida (senha, confirmação) impede o envio,
  com aviso inline — sem recarregar a página nem perder o que o usuário
  já digitou (ex.: senha). Todo campo `required` de um formulário deve
  ter `data-validityrule` correspondente; o servidor continua validando
  tudo de novo (defesa em profundidade).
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
  `httponly`, `SameSite=Lax`, `secure` somente em HTTPS; em `PROD` sem
  HTTPS o app aborta — o container de dev roda em HTTP (`localhost:8082`),
  logo `APP_ENV=dev` (nunca `prod` no dev). `Lax` (não `Strict`) porque o
  callback do Google volta de outro site via redirecionamento GET de nível
  superior e precisa do cookie da sessão para validar o `state`; os POSTs
  seguem protegidos pelo token CSRF.
- CSRF: token `bin2hex(random_bytes(32))` na sessão, emitido pelo componente
  `form/csrf.php` e por `<meta name="csrf">`. Validado em **todo POST**
  pelo `Router` antes do dispatch, e o id de sessão é regenerado no login.

## Schema inicial

Autenticação **decidida e implementada** em 29/12/2026 em
`../../docs/sql/001_autenticacao.sql` (identidade separada de credenciais,
modelo do rascunho academia: `usuarios` + `credenciais` +
`tokens_verificacao` — ver nota abaixo). As demais tabelas seguem
proposta, a confirmar antes da próxima migration.

```sql
-- usuarios: id, nome, email (único, sem distinção de maiúsculas),
--          email_confirmado_em (NULL), criado_em, atualizado_em
-- credenciais: id, usuario_id (FK), provider ('local' | 'google'),
--          senha_hash (só 'local'), google_subject (só 'google', único)
-- tokens_verificacao: id, usuario_id (FK), tipo ('confirmacao' | 'reset_senha'),
--          token_hash, expira_em, usado_em
--   (token em texto claro NUNCA é guardado; só o hash)

-- categorias: id (PK, BIGSERIAL — ligada aos lançamentos), usuario_id (FK),
--             parent_id (FK p/ si mesma, NULL = nível 1; preenchido = nível 2),
--             nome, ordem (1..99, só apresentação dentro do escopo
--             usuario_id + parent_id; ver "Categorias" abaixo)
--             Sem campo `tipo` receita/despesa: o sinal do valor decide
--             (item 6 do planejamento); categoria serve aos dois sinais.

-- contas: id, usuario_id (FK), ordem (única por usuário, só apresentação),
--         apelido (único por usuário, case-insensitive), descricao,
--         tipo ('ContaCorrente' | 'Investimento'), data_inicio +
--         saldo_anterior_centavos (base manual opcional, sempre juntas).
--         Saldo é calculado (base + lançamentos); nenhum saldo guardado
--         (decidido e implementado em 30/12/2026, ver seção abaixo)

-- cartoes: id, usuario_id (FK), apelido (único por usuário), bandeira,
--          dia_fechamento (1-31), dia_vencimento (1-31)
--          -- pendente: confirmar que são dias do mês e limites de 30/31 dias

-- lancamentos: id, usuario_id (FK), data, descricao,
--             valor_cents (inteiro SIGNED: > 0 receita, < 0 despesa; sem campo de tipo),
--             categoria_id (FK para categoria principal ou subcategoria, NULL = sem categoria),
--             conta_id (FK, NULL), cartao_id (FK, NULL),
--             criado_em, atualizado_em
-- parcelas_previstas: id, lancamento_id (FK), numero_parcela, fatura_ano_mes,
--             vencimento_previsto, valor_cents
--   (previsão de faturas do item 4.2; regra de fechamento e parcelas
--    definidas no planejamento — confirmar se compra é lançamento realizado
--    ou só previsão até o pagamento da fatura)
-- recorrencias: a definir (identificação por x meses, item 4.1)
```

> **Decisão (29/12/2026):** adotado o modelo separado do rascunho
> (`usuarios` / `credenciais` / `tokens_verificacao` em
> `docs/sql/001_autenticacao.sql`), em vez de `senha_hash`/`google_subject`
> direto em `usuarios` — mais extensível para o vínculo futuro com o Google.
> Não foi copiado o `UserRepository` do rascunho: ele gravava
> `users (name, email, password)`, colunas que o SQL dele não tem — os
> repositories desta app foram escritos contra o schema real desta migration.

Decisões já assumidas (confirmar no planejamento):

- Valores em **centavos (inteiro, com sinal)** para evitar erro de ponto
  flutuante; receita = positivo, despesa = negativo.
- Datas como `date` no banco; dias de fechamento/vencimento de cartão como
  inteiro 1–31 (a confirmar).
- `categoria_id` é **opcional** (`NULL`) — o lançamento pode ser criado
  sem categoria e completado depois.
- Toda tabela de dados pertence a um `usuario_id`: dados isolados por
  usuário autenticado.

## Autenticação (implementada e testada em 29/12/2026)

- **E-mail/senha:** cadastro (`/cadastro`), login (`/login`), logout
  (`POST /sair`), confirmação de e-mail (`GET /confirmar-email?token=...`,
  token 24 h) e reset de senha (`/recuperar-senha` → `/redefinir-senha`,
  token 1 h, resposta genérica). Tokens de uso único, só hash (SHA-256) no
  banco; senhas com `password_hash`. Senha nova (cadastro, reset e
  “Meus dados”): ao menos 8 caracteres, minúscula, maiúscula, dígito e
  símbolo — validada no frontend (`App.js`, ao digitar e bloqueando o
  submit, com checklist inline) e no backend (`AuthService::senhaFraca`).
  CSRF validado em todo POST, sessão
  regenerada no login, rotas protegidas por `Auth::requireAuth()`,
  404/405 no Router. **Confirmação bloqueia o acesso** (decidido em
  29/12/2026): o cadastro não faz login e o login por senha é recusado
  até o link ser usado; reenvio em `/confirmacao/reenviar`. Envio por **Resend,
  via API HTTPS** (decidido em 2026-12-28: conta criada e teste de API ok;
  domínio de envio `lsoares.dev.br` configurado na Resend/Cloudflare — sem
  credencial neste documento). Só via variáveis de ambiente:
  `RESEND_API_KEY`, `RESEND_FROM` (endereço no domínio verificado) e
  `RESEND_FROM_NAME` — sem SMTP. Em dev a API envia e-mail real, então
  testes só com endereço próprio. Se o Resend não estiver configurado,
  o cadastro/reset prosseguem e o envio é pulado com aviso no log.
- **Google (OAuth 2.0 implementado, sem SDK):** `GoogleAuthService` fixa
  callback `/auth/google/callback` (derivada de `APP_URL`), escopos
  `openid email profile` e guarda `isConfigured()` (placeholders contam
  como não configurado; sem credenciais, 503). Fluxo: `startFlow()`
  gera `state` na sessão (uso único, 10 min) e redireciona para a
  autorização; o callback valida o state, troca o `code` por `id_token`
  (`exchangeCode`) e verifica a assinatura **localmente contra o JWKS
  do Google** (`verifyIdToken`: RS256, `iss`/`aud`/`exp`), sem confiar no
  payload sem validar. A intenção guardada na sessão despacha o
  callback: `login` → `AuthService::handleGoogleIdentity` ou `vincular`
  → `linkGoogleAccount` ("Meus dados"). Falhas viram a view genérica
  `errors/google_failed`. **Fusão decidida em 29/12/2026** (qualquer
  direção, uma só conta): `handleGoogleIdentity` (login/criação via
  Google; e-mail de conta por senha recebe o vínculo do `sub`) e
  `linkGoogleAccount` (vínculo manual, só @gmail.com e mesmo e-mail).
  Credenciais só em `GOOGLE_OAUTH_CLIENT_ID` /
  `GOOGLE_OAUTH_CLIENT_SECRET` do ambiente. Login testado de ponta a
  ponta no navegador em 29/12/2026 (client Web no Google Cloud com a
  URI local registrada).
- **Meus dados** (`/meus-dados`, `ProfileController`): definir/alterar
  senha (exige a atual se já houver), trocar o e-mail de registro
  (desvincula o Google se houver — com aviso na tela; exige senha
  atual, ou define senha se a conta era só Google; novo e-mail nasce
  não confirmado e a sessão é encerrada) e desvincular o Google (só
  com senha local).

## Categorias (implementadas em 29/12/2026 — `docs/sql/002_categorias.sql`)

- **Modelo:** `categorias (id BIGSERIAL PK, usuario_id FK, parent_id FK p/ si
  mesma, nome, ordem, criado_em, atualizado_em)`. Lista é **por usuário**:
  toda consulta e escrita filtra por `usuario_id` do autenticado. Dois
  níveis: `parent_id` NULL = nível 1; preenchido = nível 2 (sub sob
  nível 1 — o `Service` rejeita nível 3; a FK sozinha não impede).
  Nome único (case-insensitive) dentro do escopo (nível 1, ou as
  subcategorias de um mesmo pai), imposto também por índice único.
- **Código 01 / 01.01 é calculado, não guardado:** na leitura,
  `CategoriaService::listarArvore()` enumera os irmãos por `ordem` e monta
  `%02d` (nível 1) e `%02d.%02d` (nível 2). Não é coluna nem chave — não há
  código duplicado/lacuna para corrigir. `id` (auto-incremento, invisível)
  é a PK e a referência dos lançamentos: reorganizar a lista só troca `ordem`
  e nunca altera `id`, logo lançamentos registrados não mudam. Mover um item
  para cima/baixo troca `ordem` com o irmão vizinho numa transação (sentinela
  0 em `CategoriaRepository::trocarOrdem`, que nunca persiste); mover um
  nível 1 move a árvore inteira, pois os filhos ligam por `parent_id`.
  Máximo de 99 itens por escopo (limite do código de 2 dígitos).
- **Sem `tipo` receita/despesa** nesta fase: o sinal do valor é a fonte da
  verdade (item 6) e a categoria serve aos dois sinais. **Sem exclusão**
  nesta fase: a política (desativar vs. excluir, e o que fazer com
  lançamentos) segue pendente no planejamento item 5.
- **Tela / fragmento:** `CategoriaController` (`GET /categorias`,
  `POST /categorias`, `POST /categorias/renomear`, `POST /categorias/mover`)
  + `Views/categorias/partials/painel.php`. Com `X-Requested-With:
  XMLHttpRequest` devolve só o fragmento; acesso direto devolve a página
  completa `Views/categorias/index.php`. Os POSTs devolvem o painel
  recarregado (com `errors`/`old` e formulário reaberto em caso de falha).
- **Área de operação da home:** `Views/home/index.php` tem
  `<div id="area-operacao">` com `Views/home/partials/area_operacao.php`
  (acesso rápido). O item **Categorias** dos menus mobile/desktop usa
  `data-action="abrir-area" data-url="/categorias"`; o `App.js` faz `fetch`
  e substitui o `#area-operacao` (`App.loadArea`/`replaceArea`, que
  preserva a sublista aberta — no máximo uma: é acordeão, só uma nível 1
  expandida por vez, também no `toggleSubcategorias`). `GET /home` em AJAX
  devolve só o `area_operacao` para o botão "← Início" voltar sem reload.
  Expandir um nível 1, abrir o formulário de nome (novo/editar) e salvar/
  mover são locais via JS delegado (`data-action`/`data-form`); o servidor
  revalida e devolve o painel. Formulários criados pelo JS usam o token CSRF
  de `<meta name="csrf">` do `layout/head`.
- **Filtros em área AJAX:** filtros GET de painéis carregados na home usam
  `data-form` e `App.submitAreaGetForm`; o JS serializa os controles na query,
  envia `X-Requested-With: XMLHttpRequest` e substitui só `#area-operacao`.
  O controller preserva a rota GET normal para acesso direto, que renderiza a
  página completa com cabeçalho. Assim, aplicar filtros não remove a navegação.
- **Ordenar na tela (só apresentação, não muda regra):** cada item tem
  botão de editar como ícone Font Awesome (`fa-pen-to-square`, CDN no
  `layout/head`). Ao lado de "+ Nova categoria" e de cada "+ Nova
  subcategoria" há um checkbox **Ordenar** por escopo (nível 1 ou os
  filhos daquele pai): desligado (padrão) só o editar aparece; ligado, o
  editar some e os ↑/↓ aparecem no mesmo lugar. Com um formulário aberto,
  os topos "Nova + Ordenar" ficam ocultos. O estado do checkbox é
  preservado pelo `replaceArea` junto com a sublista aberta.

## Contas e importação de extratos (implementadas em 30/12/2026 — `docs/sql/003_contas_movimentos.sql`)

- **Tabelas:** `contas` (id BIGSERIAL PK invisível, usuario_id, ordem
  automática (última + 1) e só trocada ao mover na lista, apelido ≤ 20, descrição ≤ 100, tipo
  `ContaCorrente`/`Investimento`, data_inicio + saldo_anterior_centavos —
  base manual opcional, preenchida na edição), `importacoes_extrato`
  (controle da importação: criado_em, conta, data_inicial/final, saldos
  inicial/final, formato_detectado, nome/tamanho/hash do arquivo,
  conteudo_bruto BYTEA, dados_json JSONB com os dados decodificados,
  status, contadores, erro) e `lancamentos` (movimento/fluxo de caixa:
  data, descricao, valor_centavos com sinal — positivo receita, negativo
  despesa —, categoria_id (categoria principal ou subcategoria), conta_id, origem
  `extrato`/`ajuste`/`manual`, importacao_id, chave_dedup única por
  (usuario_id, conta_id)).
- **Dinheiro em centavos `BIGINT`**, nunca float: `App\Services\Moeda`
  faz parse/format de valores BR (`1.234,56`, `(50,00)`, `1234.56`).
  Apelido único por usuário (case-insensitive); `ordem` única por usuário.
- **Criação** só com apelido/descrição/tipo (a `ordem` é atribuída
  automaticamente, última + 1, e não aparece no formulário). **Edição**
  aceita a base manual (data de início + saldo anterior, sempre juntas) **ou**
  upload de extrato: o extrato mais antigo ainda sem base define
  `data_inicio`/`saldo_anterior` (só quando ainda nulos).
- **Parsers sem dependências novas** (`App\Services\ExtratoParser`):
  CSV/TXT (grade com cabeçalho data/descrição/valor/saldo ou
  crédito/débito, ou linhas livres), OFX (STMTTRN + FITID),
  XLSX (ZipArchive + XML), PDF só com texto extraível (Tj/TJ em streams
  FlateDecode — escaneado recusado). XLS (binário BIFF, o formato
  exportado pelo netbanking) está fora da lista de permitidos — exportar
  como CSV/XLSX. **PDF via Gemini (02/01/2027):** com conta de serviço
  configurada (`GOOGLE_APPLICATION_CREDENTIALS`), PDF desvia para
  `GeminiExtratoService` (Vertex AI, OAuth2 JWT, modelo
  `gemini-3.5-flash-lite` via `GEMINI_MODEL`, endpoint global
  `aiplatform.googleapis.com`): o modelo devolve JSON normalizado no
  formato de `ExtratoParser::parse()` e a validação de saldos é a mesma
  (`ExtratoParser::concluir()`, compartilhada com `finalizar()`).
  `GeminiExtratoService` é só adaptador de domínio sobre `GeminiCliente`
  (camada genérica de `generateContent`: OAuth2/JWT, cache de token,
  `gerarJson()`/`gerarTexto()`) — reutilizável por outros recursos
  (faturas de cartão, análise de orçamento). Sem credencial, PDF volta
  ao parser local; XLS BIFF continua recusado (a API não aceita o
  formato em nenhum mimeType). `dados_json` registra `fonte`
  (`gemini`|`parser`) e `modelo`. Saldo inicial/final derivados quando um deles é
  conhecido (coluna saldo ou LEDGERBAL). O parser distingue saldo
  *informado* (SALDO ANTERIOR, cabeçalho, último saldo da coluna,
  LEDGERBAL) de saldo derivado e confere, quando os dois são
  informados, `saldo_inicial + soma dos movimentos == saldo_final`;
  divergência cancela a importação antes de gravar (ex.: PDFs cujo
  saldo da coluna não é saldo corrente geral).
- **Dedup:** chave canônica independente do formato = data+valor+
  descrição normalizada (minúsculas, sem acento/pontuação, espaços
  colapsados), com índice de ocorrência para movimentos idênticos no
  mesmo arquivo. FITID do OFX é preservado no parse, mas não é chave:
  antes, `fitid:` nunca colidia com `mov:`, e importar o OFX sobre um
  CSV/TXT já importado duplicava todos os movimentos. A detecção
  também compara (data, valor, descrição normalizada) com os
  lançamentos já existentes, cobrindo chaves legadas `fitid:`/`mov:`;
  reimportar o mesmo período em qualquer formato não duplica — e
  remove cópias pré-existentes excedentes (mais cópias no banco do que
  ocorrências no arquivo), mantendo as primeiras por id, dentro da
  mesma transação. O upload
  é registrado em `importacoes_extrato` mesmo quando tudo é duplicado.
  Ao final da importação (dentro da transação) confere-se que todo
  movimento foi inserido ou reconhecido como duplicado e que os
  saldos informados conferem; falha desfaz tudo (rollback).
- **Gap → ajuste:** âncoras = saldo anterior manual + importações com
  saldos, ordenadas por `data_inicial`. A cada importação os ajustes de
  sistema da conta são recalculados do zero: para cada par consecutivo
  onde `saldo_final` da anterior ≠ `saldo_inicial` da seguinte, insere
  um lançamento `origem='ajuste'` com a diferença (data = dia anterior à
  data_inicial seguinte, ou a própria data_inicial se consecutiva),
  na categoria `Ajustes` / subcategoria `Ajuste de extrato` (criada se
  faltar). Preencher o gap numa importação posterior remove o ajuste.
  Importações fora de ordem são tratadas pela data, não pela ordem de
  upload. Instrução na tela: importar do extrato mais antigo, sugerido
  máx. 1 ano por vez.
- **Tela:** `ContaController` (`GET/POST /contas`, `POST /contas/editar`
  com `$_FILES['arquivo']`, `POST /contas/mover`) +
  `Views/contas/partials/painel.php`, mesmo padrão AJAX das categorias;
  o modo **Ordenar** da lista mostra ↑/↓ (troca de `ordem` com o
  vizinho, como nas categorias); o formulário de edição mostra o
  histórico de importações da conta. `ImportacaoExtratoService` orquestra
  parse → registro → dedup → recálculo de ajustes numa transação.
- **Tela direta de importação** (`ImportacaoExtratoController`,
  `GET/POST /importar-extrato`, `Views/extratos/`): mesmo processo da
  edição de contas, mas sem exibir os dados completos da conta — só um
  listbox com o `apelido` e o upload. Primeira conta pré-selecionada; a
  seleção é preservada após importar. Acessos: botão de acesso rápido na
  home e menus Lançamentos (desktop e mobile). Sem contas, mostra a
  mensagem e um botão para `/contas`. `ImportacaoExtratoService::importar()`
  é reutilizado sem alteração.
- **Status de importação:** `ImportacaoExtratoService::resumirImportacoes()`
  (puro, sem banco) + `statusDaConta()`: último registro importado
  (`MAX(data_final)`) e períodos faltantes — intervalos entre períodos
  importados contíguos, incluindo o início da conta quando há saldo
  anterior definido; dias sem movimento dentro de um período importado
  não geram lacuna. Intervalo de datas entre âncoras só é lacuna quando
  o `saldo_inicial` da próxima âncora difere do `saldo_final` da
  anterior — saldo igual prova continuidade, mesmo sem movimento nos
  dias entre os períodos. Exibido nas duas telas como "Último registro
  importado: DD/MM/AAAA" / "Nenhum extrato importado ainda nesta conta."
  e "Falta período X a Y". Na tela de contas, o status vai em
  `data-status` do botão de editar e é renderizado pelo `App.js`.

## Cartões (implementados em 01/01/2027 — `docs/sql/004_cartoes.sql`)

Cadastro apenas, nesta fase: `cartoes` com `descricao` (<= 20,
única por usuário, case-insensitive), `dia_fechamento` e `dia_pagto`
(dias do mês 1..31, padrão da fatura) e `conta_id` (conta bancária
do usuário, FK `RESTRICT`, que será debitada na fatura). Sem
bandeira/apelido, ordem ou previsão de faturas — importação de
faturas fica para uma fase posterior.

Fluxo: `CartaoController` (GET/POST `/cartoes`, AJAX → fragmento
`cartoes/partials/painel`) → `CartaoService::criar` (valida
descrição, dias e que a conta pertence ao usuário) →
`CartaoRepository`. O painel abre sem formulário: só o botão
"incluir Cartão" (`data-action="incluir-cartao"` → `GET
/cartoes/novo`, formulário de cadastro com listbox de contas e a
primeira pré-selecionada, com `old` preserva o valor enviado; botões
Cadastrar cartão/Cancelar lado a lado, Cancelar recarrega `/cartoes`)
e a listagem (descrição, dias e apelido da conta de débito, join com
`contas`). Submit via `App.submitAreaForm` (`data-form="cartao-criar"`).
Edição: a descrição na lista tem aparência de link
(`data-action="editar-cartao"`) que carrega o painel em modo de
alteração via `GET /cartoes/editar?id=` (mesmo formulário
preenchido, `data-form="cartao-editar"`, botões Salvar/Cancelar lado
a lado). O `POST /cartoes/editar` vai a `CartaoService::editar`
(unicidade exclui o próprio cartão).
Testes: `tests/Integration/CartaoServiceTest.php` e
`tests/Unit/CartoesPainelTest.php`.

## Convenções

- Todo POST de formulário é barrado pelo JavaScript se falhar na validação
  JS dos campos obrigatórios (ver “Front-end”); o servidor revalida tudo.
- Nomes em português no domínio (lancamento, categoria); SQL em português também.
- Erros de banco não expõem detalhes ao usuário; log local apenas.
- Nenhuma credencial no código — conexão montada a partir de `DB_*` do ambiente,
  credenciais OAuth e `RESEND_*` também só via ambiente.

## Implicações para o container

O padrão acima fixa decisões que o `container/` respeita (implementado em
`container/`, detalhe em `../../container/README.md`):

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

- [x] Schema de autenticação decidido e aplicado (`docs/sql/001_autenticacao.sql`);
      autenticação por e-mail/senha e **Google OAuth implementados e
      testados** (CSRF, 404/405, guard, regeneração de sessão no login,
      fusão de conta, "Meus dados").
- [x] Schema de contas e movimentos decidido e aplicado
      (`docs/sql/003_contas_movimentos.sql`): saldo calculado (base
      manual + lançamentos), sem saldo guardado; importação de extratos
      com controle próprio e ajuste de gap.
- [x] Tela direta de importação (`/importar-extrato`, 31/12/2026) e
      status de importação (último registro + períodos faltantes,
      01/01/2027), nas duas telas.
- [ ] Confirmar schema das demais tabelas (parcelas/faturas,
      recorrências, tipo em categorias).
- [ ] Migrations: SQL manual versionado em `docs/sql/` (001 aplicado
      manualmente no Postgres do container, sem auto-migrate). Reavaliar
      ferramenta só se o volume de migrations justificar.


## Lançamentos manuais e previsão de cartão

`LancamentoController` atende `GET/POST /lancamentos`, no mesmo painel
AJAX da home. No desktop, o formulário alinha os controles em colunas
proporcionais; no mobile, mantém campos empilhados e parcelas ao lado do
valor. A ajuda de Valor abre num tooltip circular `?`. Após salvar, a data
selecionada é mantida; uma abertura nova usa a data de hoje. `LancamentoService` valida data (hoje ou anterior), valor e propriedade
da conta/cartão. A tela de valor aceita dígitos, monta centavos da direita
para a esquerda e apresenta separador brasileiro (ex.: `123456` →
`1.234,56`), formato aceito por `Moeda::parse`. Na conta, um seletor
separado define receita ou despesa; no cartão, o valor sempre é despesa.
Conta bancária grava um
`lancamentos.origem='manual'` na data escolhida. Evento de cartão grava
`eventos_cartao` e suas parcelas em `parcelas_cartao_previstas`; cada
parcela também cria `lancamentos.origem='previsao_cartao'` na conta
bancária vinculada ao cartão, na data de pagamento prevista. As gravações
do evento, parcelas e fluxo são atômicas.

O valor no cartão é o total da compra. O ciclo de primeira parcela usa o
dia de fechamento: data da compra até o fechamento (inclusive) usa o
pagamento daquele mês; depois do fechamento usa o pagamento do mês
seguinte. Meses curtos limitam o dia de pagamento ao último dia do mês.
As parcelas distribuem o valor absoluto em centavos; os centavos restantes
vão às primeiras parcelas. Cartão é sempre despesa: o evento e todas as
parcelas guardam valores negativos, mesmo quando o usuário digita valor
positivo; a soma corresponde ao negativo do total informado. Quantidade aceita: 1 a 120.
`previsao_cartao` é tratada como movimento futuro previsto, distinto de
movimento manual/extrato. O lançamento aceita descrição opcional de até
30 caracteres. Categoria principal e subcategoria têm seletores dependentes ordenados
pela ordem cadastrada. A classificação grava apenas um `categoria_id`:
a subcategoria selecionada, quando existe, senão a categoria principal;
`categorias.parent_id` permite recuperar a hierarquia. O checkbox sem
classificação grava `NULL`. `lancamentos` e `eventos_cartao` têm um campo
`categoria_id` cada. O evento mantém a classificação original da compra;
cada parcela no fluxo usa `Cartões` / `Fatura Agrupada`, criada por
usuário se ainda não existir.

`View::assetUrl()` acrescenta o MD5 de `public/js/App.js` e
`public/css/app.css` às URLs, para o navegador baixar o arquivo quando o
conteúdo mudar, inclusive após um F5 simples.

O painel também apresenta o histórico com filtros de fonte (Todos por
padrão), período, ordem e categoria. Cartões podem ser consultados pela
data da compra ou pelo vencimento de cada parcela. `LancamentoHistoricoRepository`
mantém as consultas limitadas ao usuário autenticado. O formulário fica
recolhido até ser solicitado e fica no container superior antes da tabela;
Cancelar fecha o formulário e um salvamento concluído retorna ao painel
fechado. O duplo clique numa linha diária abre edição, e uma parcela de cartão
identifica o evento pai. Ao salvar uma compra de cartão, suas linhas previstas
são substituídas dentro da transação. Os filtros na home são enviados por
AJAX para substituir apenas `#area-operacao`, preservando o cabeçalho e os
menus. As tabelas usam largura automática e ficam centralizadas; as colunas
numéricas ficam alinhadas à direita e os valores são exibidos no padrão pt-BR
sem o prefixo `R$`.

Migrations: aplicar `docs/sql/005_eventos_cartao.sql`,
`docs/sql/006_classificacao_lancamentos.sql` e
`docs/sql/007_categoria_unica.sql` manualmente ao banco de desenvolvimento;
`app/tests/setup-test-db.sh` aplica as migrations 001–007 no banco de teste.
