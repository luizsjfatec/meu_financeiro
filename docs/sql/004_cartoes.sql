-- 004_cartoes.sql — Cadastro de cartões de crédito.
--
-- Aplicar manualmente contra o serviço db do container (sem auto-migrate):
--   docker exec -i meu_financeiro-db-1 sh -c \
--     'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < docs/sql/004_cartoes.sql
-- Idempotente: pode rodar de novo sem erro (IF NOT EXISTS).
-- Nenhuma credencial, senha ou token neste arquivo.
--
-- Decisões (ver app/doc/ARQUITETURA.md, "Cartões"):
-- * `cartoes`: PK `id` (BIGSERIAL) invisível ao usuário; `descricao`
--   (<= 20) é a referência exibida nas outras telas, única por usuário
--   (case-insensitive, como o apelido de contas). `dia_fechamento` e
--   `dia_pagto` são dias do mês (1..31) padrão da fatura. `conta_id`
--   aponta para a conta bancária que será debitada na fatura.
--   Sem bandeira/apelido nem previsão de faturas nesta fase.

CREATE TABLE IF NOT EXISTS cartoes (
    id             BIGSERIAL PRIMARY KEY,
    usuario_id      BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    descricao       TEXT        NOT NULL CHECK (char_length(descricao) BETWEEN 1 AND 20),
    dia_fechamento  INTEGER     NOT NULL CHECK (dia_fechamento BETWEEN 1 AND 31),
    dia_pagto       INTEGER     NOT NULL CHECK (dia_pagto BETWEEN 1 AND 31),
    conta_id        BIGINT      NOT NULL REFERENCES contas (id) ON DELETE RESTRICT,
    criado_em       TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX IF NOT EXISTS cartoes_descricao_por_usuario_idx
    ON cartoes (usuario_id, lower(descricao));

CREATE INDEX IF NOT EXISTS cartoes_usuario_idx
    ON cartoes (usuario_id);
