-- 002_categorias.sql — Categorias em 2 níveis, por usuário (fase: cadastro)
--
-- Aplicar manualmente contra o serviço db do container (sem auto-migrate):
--   docker exec -i meu_financeiro-db-1 sh -c \
--     'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < docs/sql/002_categorias.sql
-- Idempotente: pode rodar de novo sem erro (IF NOT EXISTS).
-- Nenhuma credencial, senha ou token neste arquivo.
--
-- Decisões (ver app/doc/ARQUITETURA.md, "Categorias"):
-- * Chave primária é `id` (BIGSERIAL), invisível ao usuário e ligada aos
--   lançamentos. Reorganizar a lista NÃO altera `id`, logo não altera
--   nenhum lançamento já registrado.
-- * O código exibido (01, 02, ... e 01.01, 01.02, ...) NÃO é coluna nem
--   chave: é calculado na leitura pela posição de `ordem` entre os irmãos
--   (nível 1 por `ordem`; subnível por `ordem` dentro do pai). Assim não há
--   código duplicado nem lacuna para corrigir após uma reorganização.
-- * `ordem` é a chave de apresentação dentro do escopo (usuario_id,
--   parent_id). Mover um item troca `ordem` com o irmão vizinho numa
--   transação (sentinela 0, que nunca persiste fora da transação).
-- * Dois níveis: parent_id NULL = nível 1; parent_id preenchido = nível 2.
--   Que um pai seja sempre nível 1 (sem nível 3) é imposto pelo Service —
--   único escritor desta tabela.
-- * Nomes únicos (sem distinguir maiúsculas) dentro do mesmo escopo:
--   entre os níveis 1, ou entre as subcategorias de um mesmo pai.

CREATE TABLE IF NOT EXISTS categorias (
    id           BIGSERIAL PRIMARY KEY,
    usuario_id    BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    parent_id     BIGINT     REFERENCES categorias (id) ON DELETE RESTRICT,
    nome          TEXT        NOT NULL,
    -- 1..99 = posição de apresentação. 0 é sentinela interna de troca
    -- de ordem (ver CategoriaRepository::trocarOrdem); nunca persiste.
    ordem         INTEGER      NOT NULL CHECK (ordem BETWEEN 0 AND 99),
    criado_em     TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT categorias_parent_valido CHECK (parent_id IS NULL OR parent_id <> id)
);

-- Uma `ordem` por escopo: COALESCE(parent_id, 0) porque UNIQUE trata
-- NULL como distinto e permitiria duas ordens iguais no nível 1.
CREATE UNIQUE INDEX IF NOT EXISTS categorias_ordem_por_pai_idx
    ON categorias (usuario_id, COALESCE(parent_id, 0), ordem);

CREATE INDEX IF NOT EXISTS categorias_usuario_pai_idx
    ON categorias (usuario_id, parent_id, ordem);

-- Nome único por escopo, sem distinguir maiúsculas/minúsculas.
CREATE UNIQUE INDEX IF NOT EXISTS categorias_nome_por_pai_idx
    ON categorias (usuario_id, COALESCE(parent_id, 0), lower(nome));
