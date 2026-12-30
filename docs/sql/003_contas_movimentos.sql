-- 003_contas_movimentos.sql — Contas bancárias, movimentos (fluxo de
-- caixa) e controle de importação de extratos.
--
-- Aplicar manualmente contra o serviço db do container (sem auto-migrate):
--   docker exec -i meu_financeiro-db-1 sh -c \
--     'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < docs/sql/003_contas_movimentos.sql
-- Idempotente: pode rodar de novo sem erro (IF NOT EXISTS).
-- Nenhuma credencial, senha ou token neste arquivo.
--
-- Decisões (ver app/doc/ARQUITETURA.md, "Contas, movimentos e importação
-- de extratos"):
-- * `contas`: PK `id` (BIGSERIAL) invisível ao usuário; `apelido`
--   (<= 20) é a referência exibida nas outras telas; `ordem` é só
--   apresentação, editável pelo usuário. Sem campos de banco/agência/
--   conta nesta fase. `data_inicio` + `saldo_anterior_centavos` só fazem
--   sentido juntos (saldo anterior à data de início); podem vir de edição
--   manual ou serem captados do extrato mais antigo importado.
-- * `lancamentos`: tabela de movimento do fluxo de caixa. `valor_centavos`
--   é BIGINT com sinal (positivo = receita/entrada, negativo =
--   despesa/saída — a fonte da verdade, sem campo de tipo). `origem`
--   distingue manual/extrato/ajuste. `chave_dedup` é única por
--   (usuario_id, conta_id) e impede duplicar o mesmo movimento em
--   importações sobrepostas (FITID do OFX quando houver; senão, data +
--   valor + descrição normalizada).
-- * `importacoes_extrato`: controle de cada upload — data/hora, conta,
--   período e saldos inicial/final da importação, formato detectado,
--   conteúdo bruto (BYTEA) e dados decodificados (JSONB). Ajustes de
--   gap ligam a `lancamentos` via `importacao_id` (a importação cuja
--   borda o ajuste reconcilia) e são recalculados do zero a cada nova
--   importação/edição de saldo anterior — preencher o gap exclui o
--   ajuste correspondente.
-- * Dinheiro é sempre centavos (BIGINT), nunca float.

CREATE TABLE IF NOT EXISTS contas (
    id                     BIGSERIAL PRIMARY KEY,
    usuario_id             BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    apelido                TEXT        NOT NULL CHECK (char_length(apelido) BETWEEN 1 AND 20),
    descricao              TEXT        CHECK (descricao IS NULL OR char_length(descricao) <= 100),
    tipo                   TEXT        NOT NULL CHECK (tipo IN ('ContaCorrente', 'Investimento')),
    ordem                  INTEGER     NOT NULL CHECK (ordem BETWEEN 1 AND 9999),
    data_inicio            DATE,
    saldo_anterior_centavos BIGINT,
    criado_em              TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em          TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT contas_inicio_e_saldo_juntos CHECK (
        (data_inicio IS NULL AND saldo_anterior_centavos IS NULL)
        OR (data_inicio IS NOT NULL AND saldo_anterior_centavos IS NOT NULL)
    )
);

CREATE UNIQUE INDEX IF NOT EXISTS contas_apelido_por_usuario_idx
    ON contas (usuario_id, lower(apelido));

CREATE UNIQUE INDEX IF NOT EXISTS contas_ordem_por_usuario_idx
    ON contas (usuario_id, ordem);

CREATE INDEX IF NOT EXISTS contas_usuario_ordem_idx
    ON contas (usuario_id, ordem);

CREATE TABLE IF NOT EXISTS importacoes_extrato (
    id                      BIGSERIAL PRIMARY KEY,
    usuario_id               BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    conta_id                 BIGINT      NOT NULL REFERENCES contas (id) ON DELETE RESTRICT,
    criado_em                TIMESTAMPTZ NOT NULL DEFAULT now(),
    data_inicial             DATE,
    data_final               DATE,
    saldo_inicial_centavos   BIGINT,
    saldo_final_centavos    BIGINT,
    formato_detectado        TEXT        NOT NULL CHECK (formato_detectado IN ('csv', 'txt', 'ofx', 'xls', 'xlsx', 'pdf')),
    nome_arquivo             TEXT        NOT NULL,
    tamanho_bytes           BIGINT      NOT NULL CHECK (tamanho_bytes >= 0),
    hash_arquivo             TEXT        NOT NULL, -- SHA-256 (hex) do conteúdo bruto
    conteudo_bruto          BYTEA       NOT NULL,
    dados_json              JSONB       NOT NULL,
    status                  TEXT        NOT NULL DEFAULT 'ok' CHECK (status IN ('ok', 'com_ajuste', 'erro')),
    qtd_lancamentos         INTEGER     NOT NULL DEFAULT 0 CHECK (qtd_lancamentos >= 0),
    qtd_duplicados          INTEGER     NOT NULL DEFAULT 0 CHECK (qtd_duplicados >= 0),
    erro                    TEXT
);

CREATE INDEX IF NOT EXISTS importacoes_conta_data_idx
    ON importacoes_extrato (conta_id, data_inicial, data_final);

CREATE TABLE IF NOT EXISTS lancamentos (
    id              BIGSERIAL PRIMARY KEY,
    usuario_id      BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    conta_id        BIGINT      NOT NULL REFERENCES contas (id) ON DELETE RESTRICT,
    categoria_id    BIGINT      REFERENCES categorias (id) ON DELETE SET NULL,
    data            DATE        NOT NULL,
    descricao       TEXT        NOT NULL CHECK (char_length(descricao) >= 1),
    valor_centavos  BIGINT      NOT NULL CHECK (valor_centavos <> 0),
    origem          TEXT        NOT NULL CHECK (origem IN ('manual', 'extrato', 'ajuste')),
    importacao_id   BIGINT      REFERENCES importacoes_extrato (id) ON DELETE SET NULL,
    chave_dedup     TEXT        NOT NULL,
    criado_em       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX IF NOT EXISTS lancamentos_dedup_idx
    ON lancamentos (usuario_id, conta_id, chave_dedup);

CREATE INDEX IF NOT EXISTS lancamentos_conta_data_idx
    ON lancamentos (conta_id, data);
