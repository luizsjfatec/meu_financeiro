# meu_financeiro

Controle financeiro pessoal — PHP 8.4 + Apache + PostgreSQL, mobile-first.

## Estado atual (29/12/2026)

Autenticação completa e testada no container:

- Cadastro e login por e-mail/senha, com **confirmação de e-mail bloqueante**
  (token de uso único, só hash no banco, e-mail via Resend) e recuperação/reset
  de senha.
- **Login com Google (OAuth 2.0) funcionando de ponta a ponta**: troca de
  código, verificação do `id_token` contra o JWKS do Google (sem SDK) e
  **fusão de conta em qualquer direção** — e-mail do Google já cadastrado
  por senha vira uma só conta; contas Google nascem confirmadas.
- **"Meus dados"** (`/meus-dados`): definir/alterar senha, trocar e-mail de
  registro (desvincula do Google e encerra a sessão), vincular/desvincular
  Google (vínculo só para `@gmail.com`).
- Tela inicial pública (`/`) e home pós-login (`/home`) com menu mobile
  (drawer) / menu desktop com submenus e apenas 3 botões de acesso rápido
  ainda fictícios (Novo Lançamento, Saldos, Fluxo de Caixa) — as telas
  reais de finanças entram nas próximas fases.
- Branding: logotipo na tela inicial e na home, favicon e `site.webmanifest`.

Schema de autenticação em `docs/sql/001_autenticacao.sql` (aplicado à mão no
Postgres do container — sem auto-migrate).

## Estrutura

- `app/` — código da aplicação (PHP puro, sem framework). Detalhes de
  arquitetura e convenções: `app/doc/ARQUITETURA.md`.
- `container/` — Docker (Apache + PHP 8.4 + PostgreSQL 16), só para esta
  aplicação. Ver `container/README.md`.
- `docs/` — planejamento e to-do em linguagem humana:
  `docs/PLANEJAMENTO.md`.

## Rodando localmente

```bash
cp .env.example .env   # depois preencha localmente — o .env nunca é versionado
cd container
docker compose --env-file ../.env up --build
```

- Web: http://localhost:8082 · Postgres no host: `5433`
- O `--env-file` é necessário: alimenta o `db` e o `env_file` do `web`.
- Migrations são SQL manual em `docs/sql/*.sql`, aplicadas à mão contra o `db`.

## Próximos passos

1. Schema inicial do banco para os dados financeiros (lançamentos, contas,
   cartões, categorias) — `app/doc/ARQUITETURA.md`.
2. Categorias em 2 níveis (tela própria) + CRUD de lançamentos com valor de
   sinal (receita positiva / despesa negativa) e categoria opcional.
3. Listar/filtrar lançamentos, saldo do período e resumo por categoria;
   editar/excluir lançamento.
4. Contas bancárias e importação de extrato para atualizar saldos.
5. Cartões + previsão de faturas.
6. Fluxo de caixa passado/futuro e recorrentes (simulações por *x* meses).
7. Validar mobile-first em tela pequena, testar na máquina B e decidir
   deploy/URL pública (registrar a URI de callback HTTPS no Google Cloud).

Decisões pendentes de detalhe (formato de extrato, regra de parcelas,
detecção de recorrentes etc.) estão em `docs/PLANEJAMENTO.md`.

## Regras

- **Nenhum segredo versionado** — tudo via `.env` (placeholders em
  `.env.example`); o repo é público.
- Validar sempre no container antes de reportar pronto (`php -l`, `curl`,
  testes de banco quando houver).
- Commits em português, um tema por commit. Push só com pedido do usuário.

Instruções para agentes: `AGENTS.md`.
