# AGENTS.md — meu_financeiro

Aplicação pessoal de controle financeiro. PHP 8.4 + PostgreSQL, servida por Apache.
Repo público no GitHub: `luizsjfatec/meu_financeiro` (remote `git@github-financas:...`).

## Estrutura

- `app/` — código da aplicação (PHP). Detalhes de codificação: `app/AGENTS.md` e `app/doc/`.
- `container/` — Docker (Apache + PHP 8.4 + PostgreSQL) só para esta aplicação. A criar.
- `docs/` — planejamento e to-do em linguagem humana: `docs/PLANEJAMENTO.md`.
- `.env.example` — modelo de variáveis; o `.env` real nunca é versionado.

Um único repositório (app + container): o container é parte do ambiente de desenvolvimento e deve evoluir junto com o código.

## Regra absoluta: segredos

**Nenhuma informação sensível pode subir para o GitHub, que é público — nem no código, nem em comentários, nem em docs, nem em commits.**

- Senhas, tokens, chaves SSH, strings de conexão reais, credenciais de banco: **proibido** em qualquer arquivo versionado.
- Tudo que é configurável via variável de ambiente deve vir do `.env` (local) ou do ambiente do container — nunca hardcoded.
- Ao encontrar segredo versionado ou em código novo, **remover imediatamente** (e avisar o usuário para revogar/rotacionar a credencial, pois histórico de Git preserva o valor).
- `.env.example` só com placeholders (`troque-esta-senha-local`, etc.).

## Ambiente

- Desenvolvimento/teste primário: Docker nesta máquina (`container/`), PHP 8.4 + Postgres.
- Máquina B (`ssh fitserver`, PHP 8.4.16, Apache): staging/teste ocasional, não loop de desenvolvimento.
- Máquina local tem PHP 7.4 — **não** usar para validar este projeto.
- Portas locais já ocupadas (80, 443, 5432, 8080, 8081 — Tabby): usar web `8082` e Postgres `5433` no host.

## Fluxo de trabalho

- Ler este `AGENTS.md` (e o `app/AGENTS.md` ao mexer no código) antes de alterar.
- Validar sempre no container antes de reportar pronto: `php -l`, `curl` na página, e testes de banco quando houver.
- Commits em português, descritivos, um tema por commit. Não criar commit nem fazer push sem pedido explícito do usuário.
- Ao implementar recursos, atualizar a documentação técnica e o planejamento humano pertinentes. Acesso ao banco Docker local está autorizado para migrations e validação necessárias; manter os testes isolados no banco `*_test`.
