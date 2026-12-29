# Planejamento — meu_financeiro

> Documento humano de requisitos e planejamento. Atualizado em 29/12/2026
> (tela inicial + registro/login por e-mail/senha implementados; Google
> OAuth apenas preparado). Requisitos: mobile-first, autenticação, fluxo
> de caixa, cartões de crédito, categorias em 2 níveis e lançamento rápido.
> Detalhes técnicos (schema, decisões de implementação) vivem em
> `../app/doc/ARQUITETURA.md` — não duplicar as duas coisas.

## O que é

Aplicação web pessoal para controlar as finanças do Luiz: registrar receitas e
despesas, acompanhar saldos e ter uma visão simples de para onde o dinheiro vai —
no passado (o que já aconteceu) e no futuro (previsão).

## Decisões já tomadas

- **Stack:** PHP 8.4 + Apache + PostgreSQL (nada de framework por enquanto —
  código simples, direto).
- **Onde roda:** Docker nesta máquina para desenvolver/testar; máquina B
  (`fitserver`, PHP 8.4) como ambiente de teste ocasional. A máquina local
  (PHP 7.4) não é usada para este projeto.
- **GitHub:** um único repositório público `luizsjfatec/meu_financeiro`
  contendo `app/` + `container/` + `docs/`. Nada de segredos versionados —
  tudo via variáveis de ambiente (ver `../AGENTS.md`).
- **Pastas:** `app/` (código), `container/` (Docker), `docs/` (este planejamento).
- **Moeda/idioma de exibição:** R$, pt-BR (padrão, a confirmar).

## 1. Mobile-first

A aplicação deve ser **mobile-first**: o layout e os fluxos são projetados
primeiro para telas pequenas (celular) e só depois ampliados para telas maiores.

Motivo: no futuro a aplicação será acessada via mobile, quando estiver em uma
URL pública.

Implicações práticas:

- CSS base pensado para celular; desktop é a ampliação, não o contrário.
- Registro rápido de receita/despesa deve funcionar bem com o celular em mãos,
  fora de casa — ver item 7 (categoria não obrigatória).
- Não é um app nativo: é a mesma aplicação web, responsiva. App nativo fica
  fora do escopo inicial.

## 2. Login / cadastro

Acesso por **e-mail/senha** ou **autenticação via Google**. Os dados devem ser
isolados por usuário autenticado.

### 2.1 Autenticação via Google (OAuth 2.0)

O que precisa ser feito no ambiente Google, antes de implementar:

- [ ] Criar um projeto no Google Cloud Console e configurar a tela de
      consentimento OAuth (tipo *External*), incluindo nome, e-mail de suporte
      e domínios autorizados.
- [ ] Criar um **OAuth 2.0 Client ID do tipo "Web application"** e registrar
      a *Authorized redirect URI* exata usada pela aplicação (a URL do
      callback). A URI precisa ser registrada exatamente como a aplicação
      chama — qualquer diferença de host, porta ou caminho quebra o login.
- [ ] No início, a aplicação responde em `localhost` (ex.: `http://localhost:8082/...`,
      conforme `APP_URL`): registrar essa URI de callback local no console
      Google e usar apenas o caminho de callback já definido na aplicação.
- [ ] Quando houver URL pública, registrar **também** a URI HTTPS pública
      (nunca substituir a local sem atualizar a aplicação) e trocar o
      `APP_URL` do ambiente — a URI de callback é derivada de `APP_URL`,
      não hardcoded.
- [ ] Enquanto o app estiver em modo de teste (*Testing*), só os e-mails
      cadastrados como usuários de teste conseguem entrar, e o Google exibe
      aviso de app não verificado. Publicar/submeter o app é passo posterior,
      quando a URL pública existir.
- [ ] Solicitar apenas os escopos mínimos: `openid`, `email` e `profile`
      (identidade). Não é Gmail nem acesso a arquivos — nada de escopos
      sensíveis sem necessidade.
- [ ] Guardar `GOOGLE_OAUTH_CLIENT_ID` e `GOOGLE_OAUTH_CLIENT_SECRET` **só
      em variáveis de ambiente** (`.env` local / ambiente do container),
      nunca no código nem em docs versionados. Ver placeholders em
      `.env.example`.
- [x] Caminho do callback fixado nesta fase: `/auth/google/callback`
      (derivada de `APP_URL`; ver `GoogleAuthService`).
- [x] Regra de vínculo de conta — **decidido em 29/12/2026: fusão em
      qualquer direção**. Se o e-mail do Google já existe como cadastro
      por senha, vira uma só conta (o `sub` do Google é vinculado ao
      usuário existente; contas novas nascem confirmadas). Regra já
      implementada em `AuthService::handleGoogleIdentity` /
      `linkGoogleAccount`, pronta para o callback OAuth.
- [x] **Tela "Meus dados"** (`/meus-dados`): definir/alterar senha,
      trocar o e-mail de registro (com aviso de desvinculação do
      Google quando vinculado; novo e-mail nasce não confirmado e a
      sessão é encerrada), desvincular o Google (só com senha
      cadastrada) e vincular o Google (só para e-mail @gmail.com).
      O início do vínculo manual segue preparado (503 sem credenciais).

### 2.2 Cadastro por e-mail/senha

- [x] **Confirmação de e-mail bloqueia o acesso** (decidido em
      29/12/2026): ao cadastrar, token de uso único (24 h, só hash no
      banco) e e-mail via Resend; o cadastro não faz login e o login por
      senha é recusado até o link ser usado. Há tela de reenvio
      (`/confirmacao/reenviar`). Contas criadas/vinculadas via Google
      nascem confirmadas (e-mail verificado pelo Google).
- [x] **Recuperação/reset de senha:** fluxo "esqueci a senha" com token
      de uso único (1 h, só hash), resposta genérica (não revela se o
      e-mail existe).
- [x] Senhas guardadas apenas com hash (`password_hash`), nunca em texto
      claro; tokens guardados apenas com hash.
- [ ] Envio de e-mail via **Resend, por API HTTPS** (decidido em
      2026-12-28: conta criada, teste de API ok e domínio configurado na
      Cloudflare), por variáveis de ambiente (`RESEND_*` — ver
      `.env.example`), nunca com credencial hardcoded. Não é SMTP. Em dev a
      API envia e-mail real: testar só com o próprio endereço.

## 3. Objetivo principal: fluxo de caixa passado e futuro

- **Passado:** lançamentos já realizados (receitas e despesas efetivadas),
  saldos e resumos por período/categoria.
- **Futuro:** previsão de entradas e saídas — alimentada por despesas
  recorrentes (item 4.1) e pela previsão de faturas de cartão de crédito
  (item 4.2), além de lançamentos futuros já registrados. Realizado e
  previsto devem ser distinguíveis na tela, para não misturar o que já
  aconteceu com o que é apenas expectativa.

### 3.1 Saldo de contas bancárias

- [ ] Cadastro de **contas bancárias** — pode haver mais de uma — com saldo
      de cada uma.
- [ ] O saldo pode ser **atualizado periodicamente a partir de um extrato
      padrão baixado do netbanking** (importação do arquivo), sem conexão
      direta com o netbanking do banco, pelo menos inicialmente.
- [ ] Definir: formato(s) de extrato aceitos (ex.: OFX/CSV — a confirmar por
      banco), como o saldo é guardado (campo atualizado na importação ou
      calculado a partir dos lançamentos) e como evitar duplicar um
      lançamento já importado. Pendente.

## 4. Objetivos acessórios

### 4.1 Despesas/receitas recorrentes

- [ ] Identificar despesas e receitas **recorrentes por *x* meses** (prazo a
      definir/configurável) para usar em simulações de previsão.
- [ ] Definir como a recorrência é identificada: marcação manual pelo
      usuário ou sugestão automática por similaridade (descrição, valor,
      categoria) — e quais os critérios. Pendente.
- [ ] Uma simulação é previsão, não um lançamento realizado: não deve
      poluir o fluxo de caixa do passado.

### 4.2 Gastos de cartão de crédito registrados no momento em que ocorrem

- [ ] **Cadastro de cartões** com: apelido, bandeira, **dia de fechamento
      da fatura** e **dia de vencimento** da fatura.
- [ ] Ao registrar uma despesa de cartão de crédito, indicar: **data**
      (padrão: hoje), **cartão** (pelo apelido), **valor** e **parcelas**
      (padrão: 1).
- [ ] Esse registro alimenta automaticamente o **controle de previsão de
      faturas**: registrado **até a data de fechamento** → vence na próxima
      fatura; registrado **após o fechamento** → vence na fatura seguinte.
      Em parcelas, cada parcela cai numa fatura consecutiva, a partir da
      fatura em que a compra entra.
- [ ] A **previsão de valores de faturas** alimenta a previsão de fluxo de
      caixa (item 3).
- [ ] Pendente de definição: o valor informado é o total da compra ou o
      valor de cada parcela (e como arredondar centavos ao dividir); se
      fechamento/vencimento são dias do mês (e o que fazer em meses de
      30/31 dias); e como evitar contagem dupla — a compra de cartão é um
      lançamento realizado já, ou só vira saída no fluxo de caixa quando a
      fatura é paga?

## 5. Categorias em 2 níveis

- [ ] Cadastro de **categorias** (para receitas e despesas) em **2 níveis**:
      categoria principal e subcategoria. Exemplos: `carro/combustível`,
      `carro/manutenção`, `mercado/alimentação`, `mercado/superfluos`,
      `mercado/higiene`.
- [ ] **Tela própria** para cadastrar/editar categorias (principal e
      subcategoria), separada do formulário de lançamento.
- [ ] Pendente: o tipo (receita/despesa) fica na categoria principal e a
      subcategoria herda, ou cada nível tem tipo próprio? E como tratar
      exclusão de categoria que já tem lançamentos (desativar em vez de
      excluir?).

## 6. Sinal do valor: receita positiva, despesa negativa

- Receitas são identificadas por **valor positivo** e despesas por **valor
  negativo**. O sinal é a fonte da verdade: o lançamento não tem um campo
  separado de "tipo" — a interface pode derivar a natureza do sinal (e
  apresentar o valor como entrada/saída), mas o que vale é o sinal.

## 7. Categoria não obrigatória (registro rápido via mobile)

- A associação de categoria **não é obrigatória** no lançamento, para
  permitir o registro rápido quando em ambiente externo via mobile.
- A categoria pode ser associada **posteriormente**, editando o lançamento
  já existente (receita ou despesa).
- No mínimo, data e valor devem ser obrigatórios; a categoria é opcional.
- Útil: permitir listar/filtrar lançamentos **sem categoria** para completar
  depois.

## Escopo inicial (revisado)

- [ ] Autenticação: cadastro/login por e-mail/senha (com confirmação de
      e-mail e reset de senha) e via Google (item 2).
- [ ] Registrar receita/despesa: data, descrição, valor (com sinal, item 6)
      e categoria opcional (item 7).
- [ ] Listar e filtrar lançamentos (por período, categoria e sem categoria).
- [ ] Saldo do período e resumo por categoria.
- [ ] Editar/excluir lançamento.
- [ ] Contas bancárias e atualização de saldo por extrato (item 3.1).
- [ ] Cadastro de categorias em 2 níveis, com tela própria (item 5).
- [ ] Cadastro de cartões e previsão de faturas (item 4.2).
- [ ] Fluxo de caixa passado e futuro (item 3), incluindo recorrentes
      (item 4.1) nas simulações.

Fora do escopo inicial: conexão direta com netbanking, app nativo mobile,
relatórios avançados.

## To-do (ordem sugerida)

1. [ ] Montar o `container/` (Apache + PHP 8.4 + Postgres) e validar uma
      página "olá, mundo".
2. [~] Autenticação: cadastro/login por e-mail/senha (confirmação de e-mail
      e reset de senha, Resend via API) — **feito** em 29/12/2026, com
      tela inicial pública e home pós-login com botões fictícios de
      acesso rápido. Google OAuth apenas **preparado** (rotas, callback
      fixado, escopos e guarda sem credenciais) — fluxo real pendente
      de estudo e credenciais (item 2.1). Schema de autenticação em
      `docs/sql/001_autenticacao.sql`.
3. [ ] Definir o schema inicial do banco — em `app/doc/ARQUITETURA.md`.
4. [ ] Categorias em 2 níveis (tela própria) + CRUD de lançamentos com valor
      de sinal e categoria opcional.
5. [ ] Contas bancárias e importação de extrato para atualizar saldos.
6. [ ] Cartões + previsão de faturas (item 4.2).
7. [ ] Fluxo de caixa passado/futuro e recorrentes por *x* meses (itens 3 e
      4.1).
8. [ ] Validar mobile-first em aparelho/tela pequena e testar na máquina B;
      decidir o deploy/URL pública.

## Pendente de decisão do usuário

- Google: fluxo OAuth real (troca de código/token, leitura de perfil) —
  callback e vínculo provisório já fixados acima; pendente estudo +
  credenciais no Google Cloud Console. Reavaliar vínculo/bloqueio antes
  de produção.
- E-mail: Resend (API) já decidido e domínio configurado; pendente só
  definir `RESEND_FROM` e o endereço de teste em dev (a API envia e-mail real).
- Contas: formato(s) de extrato, saldo guardado ou calculado, conciliação
  contra duplicidade.
- Recorrentes: *x* meses padrão, detecção manual ou automática e critérios.
- Cartões: valor total ou por parcela, arredondamento, fechamento/vencimento
  como dia do mês (limites de 30/31 dias) e contagem dupla compra × fatura.
- Categorias: onde fica o tipo receita/despesa e a política de exclusão.
