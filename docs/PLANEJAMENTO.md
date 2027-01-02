# Planejamento — meu_financeiro

> Documento humano de requisitos e planejamento. Atualizado em 01/01/2027
> (autenticação completa; categorias em 2 níveis; contas bancárias com
> importação de extratos — CSV/TXT/OFX/XLSX/PDF — incluindo a tela direta
> `/importar-extrato` e o status de importação com último registro e
> períodos faltantes). Requisitos: mobile-first,
> autenticação, fluxo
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

Ambiente Google e fluxo implementados em 29/12/2026 e testados de ponta a
ponta no navegador (login e vínculo). Detalhes técnicos em
`../app/doc/ARQUITETURA.md` (fluxo OAuth sem SDK, verificação do
`id_token` contra o JWKS do Google).

- [x] Projeto no Google Cloud Console e tela de consentimento OAuth
      (tipo *External*) configurados.
- [x] **OAuth 2.0 Client ID do tipo "Web application"** criado, com a
      *Authorized redirect URI* local registrada exatamente como a aplicação
      chama (`http://localhost:8082/auth/google/callback`, derivada de
      `APP_URL`).
- [ ] Quando houver URL pública, registrar **também** a URI HTTPS pública
      (nunca substituir a local sem atualizar a aplicação) e trocar o
      `APP_URL` do ambiente — a URI de callback é derivada de `APP_URL`,
      não hardcoded.
- [ ] Enquanto o app estiver em modo de teste (*Testing*), só os e-mails
      cadastrados como usuários de teste conseguem entrar, e o Google exibe
      aviso de app não verificado. Publicar/submeter o app é passo posterior,
      quando a URL pública existir.
- [x] Escopos mínimos solicitados: `openid`, `email` e `profile`
      (identidade). Nada de Gmail nem acesso a arquivos.
- [x] `GOOGLE_OAUTH_CLIENT_ID` e `GOOGLE_OAUTH_CLIENT_SECRET` só em
      variáveis de ambiente (`.env` local / ambiente do container), nunca
      no código nem em docs versionados. Ver placeholders em `.env.example`.
- [x] Caminho do callback fixado nesta fase: `/auth/google/callback`
      (derivada de `APP_URL`; ver `GoogleAuthService`).
- [x] Regra de vínculo de conta — **decidido em 29/12/2026: fusão em
      qualquer direção**. Se o e-mail do Google já existe como cadastro
      por senha, vira uma só conta (o `sub` do Google é vinculado ao
      usuário existente; contas novas nascem confirmadas). Implementado
      em `AuthService::handleGoogleIdentity` / `linkGoogleAccount` e
      exercido pelo callback OAuth real.
- [x] **Tela "Meus dados"** (`/meus-dados`): definir/alterar senha,
      trocar o e-mail de registro (com aviso de desvinculação do
      Google quando vinculado; novo e-mail nasce não confirmado e a
      sessão é encerrada), desvincular o Google (só com senha
      cadastrada) e vincular o Google (só para e-mail @gmail.com, fluxo
      OAuth real com `state` na sessão).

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
- [x] Envio de e-mail via **Resend, por API HTTPS** (decidido em
      2026-12-28: conta criada, teste de API ok e domínio `lsoares.dev.br`
      configurado na Cloudflare/Resend), por variáveis de ambiente
      (`RESEND_*` — ver `.env.example`), nunca com credencial hardcoded.
      Não é SMTP. Em dev a API envia e-mail real: testar só com o próprio
      endereço.

### 2.3 Home: navegação e acesso rápido

- [x] Layout da home implementado em 29/12/2026. A barra superior tem
      apenas o ícone e a saudação "Olá, `nome`"; **Meus Dados** e **Sair**
      saíram da barra e passaram para os menus.
- [x] **Menu mobile:** botão hambúrguer (três listras) à esquerda do
      ícone da aplicação abre um drawer com: Home · Novo Lançamento,
      Lançamentos/Histórico · Saldos, Fluxo Caixa, Cartões/Faturas ·
      Contas Bancárias, Cartões, Categorias, Recorrentes · Meus Dados,
      Sair (separadores entre os grupos).
- [x] **Menu desktop:** à direita da saudação — Home · Lançamentos
      (Novo/Histórico/Recorrentes) · Cadastro (Contas/Cartões/Categorias)
      · Relatórios (Saldos/Fluxo de Caixa/Faturas de Cartões) · Meus
      Dados · Sair. Clique abre o submenu; item sem segundo nível vai
      direto ao endpoint.
- [x] Se os 6 itens de topo não couberem na largura disponível — inclusive
      ao aumentar/reduzir o zoom — exibe-se o menu mobile em vez do
      desktop.
- [x] Acesso rápido na tela inicial com **4 botões** (acesso mais
      rápido): Novo Lançamento, Importar Extrato, Saldos e Fluxo de
      Caixa. **Importar Extrato** é real (feito em 31/12/2026 — tela
      direta `/importar-extrato`, ver item 3.1); os demais destinos de
      acesso rápido e os itens de menu ainda são fictícios, exceto
      **Contas Bancárias**, **Categorias**, **Meus Dados** e **Sair**,
      que já têm endpoint.
- [ ] Ideia registrada (a refinar na implementação): **Saldos** será um
      resumo com janelas hoje / 30 dias / 60 dias / 90 dias; **Fluxo de
      Caixa** será um relatório dia a dia.

## 3. Objetivo principal: fluxo de caixa passado e futuro

- **Passado:** lançamentos já realizados (receitas e despesas efetivadas),
  saldos e resumos por período/categoria.
- **Futuro:** previsão de entradas e saídas — alimentada por despesas
  recorrentes (item 4.1) e pela previsão de faturas de cartão de crédito
  (item 4.2), além de lançamentos futuros já registrados. Realizado e
  previsto devem ser distinguíveis na tela, para não misturar o que já
  aconteceu com o que é apenas expectativa.

### 3.1 Saldo de contas bancárias

- [x] Cadastro de **contas bancárias** — pode haver mais de uma — com saldo
      de cada uma. **Feito em 30/12/2026:** `docs/sql/003_contas_movimentos.sql`,
      tela em `/contas` (ordem automática — última + 1 — reorganizada na
      lista com o modo Ordenar, apelido ≤ 20, descrição ≤ 100,
      tipo ContaCorrente/Investimento). Saldo **calculado** (base manual de
      data de início + saldo anterior, ou do extrato mais antigo, somando os
      lançamentos) — nada de saldo guardado.
- [x] O saldo pode ser **atualizado periodicamente a partir de um extrato
      padrão baixado do netbanking** (importação do arquivo), sem conexão
      direta com o netbanking do banco, pelo menos inicialmente.
      **Feito em 30/12/2026:** CSV, TXT, OFX, XLSX e PDF com texto
      extraível; controle da importação em
      `importacoes_extrato` (conteúdo bruto + JSON decodificado);
      duplicidade evitada por chave canônica independente do formato
      (data+valor+descrição normalizada, sem acento/pontuação — FITID
      não é usado como chave); saldos inicial/final informados no arquivo
      são conferidos durante a importação e a reimportação remove
      duplicatas pré-existentes; gap entre saldos gera lançamento de
      ajuste (categoria Ajustes/Ajuste de extrato) e é removido quando
      preenchido.
- [x] **Tela direta de importar extrato** (`/importar-extrato`, feito em
      31/12/2026): listbox só com o apelido das contas + upload, sem exibir
      os dados completos da conta; acessível pelo acesso rápido da home e
      pelos menus Lançamentos (desktop e mobile); sem contas cadastradas,
      informa ao usuário e oferece botão para `/contas`. A primeira conta
      vem pré-selecionada e a seleção é preservada após importar.
- [x] **Status de importação** (feito em 01/01/2027): as duas telas de
      importação mostram a data do último registro já importado (ou que
      ainda não foi importado nenhum extrato na conta) e os períodos
      faltantes ("falta período X a Y"), calculados pelos intervalos entre
      períodos importados — sem confundir com dias sem movimento dentro de
      períodos já importados; intervalo de datas só é lacuna quando o
      saldo inicial da próxima âncora difere do saldo final da anterior.
- [x] **PDF via Gemini no Vertex AI** (feito em 02/01/2027): com conta de
      serviço configurada (`GOOGLE_APPLICATION_CREDENTIALS`), PDF é
      convertido pelo modelo `gemini-3.5-flash-lite` (OAuth2, sem API key)
      e passa pela mesma conferência de saldos e deduplicação do parser
      local; sem credencial, PDF usa o parser local. XLS binário (BIFF)
      continua recusado — a API não aceita o formato. Ver
      `app/doc/ARQUITETURA.md` (Contas e importação de extratos).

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

- [x] Cadastro de cartão com descrição, dia de fechamento, dia de
      pagamento e conta bancária vinculada (`docs/sql/004_cartoes.sql`).
- [x] Ao registrar um lançamento de cartão de crédito, indicar: **data**
      (padrão: hoje), **cartão** (pelo apelido), **valor** e **parcelas**
      (padrão: 1).
- [x] Esse registro alimenta automaticamente o **controle de previsão de
      faturas**: registrado **até a data de fechamento** → vence na próxima
      fatura; registrado **após o fechamento** → vence na fatura seguinte.
      Em parcelas, cada parcela cai numa fatura consecutiva, a partir da
      fatura em que a compra entra.
- [x] A **previsão de valores de faturas** alimenta a previsão de fluxo de
      caixa (item 3).
- [x] Lançamento permite descrição opcional (até 30 caracteres) e seleção
      ordenada de categoria principal/subcategoria. A compra do cartão guarda
      essa classificação; as previsões no fluxo usam `Cartões / Fatura
      Agrupada`. A caixa “Sem classificação” grava o único campo como nulo. O ID salvo é o da subcategoria quando selecionada, caso contrário, o da categoria principal; o vínculo pai fica em `categorias.parent_id`.
- [x] A tela usa botões lado a lado para conta/cartão, mostra cartões
      primeiro e pré-seleciona cartão quando há algum cadastrado; conta fica
      pré-selecionada quando não há cartão. O layout desktop distribui os
      campos em colunas, enquanto no mobile parcelas ficam junto do valor.
      A ajuda do campo Valor abre por um botão circular `?`.
- [x] Decisões: o valor informado é o total da compra; centavos restantes
      são distribuídos nas primeiras parcelas; cartão é sempre despesa, mesmo
      se o usuário digitar valor positivo. Na tela, o valor recebe somente
      dígitos e monta centavos automaticamente; para conta, receita/despesa
      é escolhida separadamente; datas de fechamento e pagamento
      são dias do mês e meses curtos limitam o dia ao último
      disponível. A compra não movimenta o fluxo na data de registro; cada
      previsão de parcela é lançada no fluxo na data prevista de pagamento.
      Implementado em `docs/sql/005_eventos_cartao.sql` e
      `LancamentoService` (01/01/2027).

### 4.3 Histórico de lançamentos

- [x] `/lancamentos` apresenta Conta/Cartão, fonte Todos por padrão, período
      do mês anterior ao próximo, ordem crescente/decrescente e filtros de
      categoria pai/subcategoria.
- [x] Cartão pode ser consultado pela data de registro ou pelo vencimento
      de parcelas; há listagem diária e resumos mensais. Tabelas ficam com
      largura automática e centralizadas.
- [x] O formulário existente abre por Novo Lançamento e pode ser cancelado.
      Duplo clique na listagem diária abre edição; em cartão, a parcela aponta
      para o evento pai e salvar substitui as previsões numa transação.
- [x] Na home, aplicar filtros atualiza só a área de operação por AJAX,
      preservando cabeçalho e menus. O formulário abre no container superior;
      as tabelas alinham valores à direita e exibem números sem `R$`.

## 5. Categorias em 2 níveis

- [x] Cadastro de **categorias** (para receitas e despesas) em **2 níveis**:
      categoria principal e subcategoria. Exemplos: `carro/combustível`,
      `carro/manutenção`, `mercado/alimentação`, `mercado/superfluos`,
      `mercado/higiene`. Lista **por usuário**, com código automático de
      apresentação `01`, `02`… e `01.01`, `01.02`… (não é chave primária:
      a PK é um auto-incremento invisível ligado aos lançamentos; reorganizar
      a lista — subir/descer um item ou uma árvore inteira — não altera os
      lançamentos). Feito em 29/12/2026 (`docs/sql/002_categorias.sql`).
- [x] **Tela própria** para cadastrar/editar categorias (principal e
      subcategoria), separada do formulário de lançamento: ocupa a área de
      operação da home via AJAX (sem recarregar), com `/categorias` como
      página completa em acesso direto.
- [ ] Pendente: o tipo (receita/despesa) fica na categoria principal e a
      subcategoria herda, ou cada nível tem tipo próprio? (Nesta fase a
      categoria não tem tipo: o sinal do valor decide, item 6.) E como tratar
      exclusão de categoria que já tem lançamentos (desativar em vez de
      excluir?) — exclusão ainda não implementada.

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

- [x] Autenticação: cadastro/login por e-mail/senha (com confirmação de
      e-mail e reset de senha) e via Google (item 2).
- [x] Registrar receita/despesa ou compra de cartão: data, valor, descrição
      opcional e categoria opcional; registro em cartão gera previsão de fatura.
- [ ] Listar e filtrar lançamentos (por período, categoria e sem categoria).
- [ ] Saldo do período e resumo por categoria.
- [ ] Editar/excluir lançamento.
- [x] Contas bancárias e atualização de saldo por extrato (item 3.1).
- [x] Cadastro de categorias em 2 níveis, com tela própria (item 5).
- [x] Cadastro de cartões, eventos de cartão e previsão inicial de faturas
      no fluxo de caixa (item 4.2).
- [ ] Fluxo de caixa passado e futuro (item 3), incluindo recorrentes
      (item 4.1) nas simulações.

Fora do escopo inicial: conexão direta com netbanking, app nativo mobile,
relatórios avançados.

## To-do (ordem sugerida)

1. [ ] Montar o `container/` (Apache + PHP 8.4 + Postgres) e validar uma
      página "olá, mundo".
2. [x] Autenticação: cadastro/login por e-mail/senha (confirmação de
      e-mail bloqueante e reset de senha, Resend via API) e **Google
      OAuth real** (state, troca de código, verificação JWKS local, fusão
      de conta) — **feito e testado** em 29/12/2026, com tela inicial
      pública, "Meus dados" e home pós-login com menus
      mobile/desktop e acesso rápido (itens 2.1 e 2.3). Schema de
      autenticação em `docs/sql/001_autenticacao.sql`.
3. [x] Schema inicial do banco — `docs/sql/001_autenticacao.sql`,
      `002_categorias.sql` e `003_contas_movimentos.sql` (detalhes em
      `app/doc/ARQUITETURA.md`).
4. [x] Registro de lançamentos em conta e cartão com categoria opcional,
      máscara de valor e previsão de parcelas. Permanecem listagem, filtro,
      edição e exclusão dos lançamentos.
5. [x] Contas bancárias e importação de extrato para atualizar saldos —
      **feito e testado** em 30/12/2026 (64 testes PHPUnit, validação HTTP
      autenticada no container).
6. [x] Cartões + previsão inicial de faturas (item 4.2); conciliação com
      faturas importadas permanece pendente.
7. [ ] Fluxo de caixa passado/futuro e recorrentes por *x* meses (itens 3 e
      4.1).
8. [ ] Validar mobile-first em aparelho/tela pequena e testar na máquina B;
      decidir o deploy/URL pública.

## Pendente de decisão do usuário

- Google: fluxo OAuth real implementado e testado com a URI local. Ao
  publicar (URL pública), registrar a URI HTTPS e submeter/publicar o
  app no Google Cloud; reavaliar vínculo/bloqueio antes de produção.
- E-mail: Resend (API) implementado e domínio configurado; em dev a API
  envia e-mail real — testes só com o próprio endereço.
- Contas: formatos aceitos (CSV/TXT/OFX/XLSX/PDF-texto) e saldo
  calculado decididos em 30/12/2026; XLS binário (BIFF, o formato
  exportado pelo netbanking) retirado da lista em 31/12/2026 após
  teste com extrato real — exportar como CSV/XLSX. PDF escaneado
  também fica de fora.
- Recorrentes: *x* meses padrão, detecção manual ou automática e critérios.
- Cartões: valor total ou por parcela, arredondamento, fechamento/vencimento
  como dia do mês (limites de 30/31 dias) e contagem dupla compra × fatura.
- Categorias: onde fica o tipo receita/despesa e a política de exclusão.
