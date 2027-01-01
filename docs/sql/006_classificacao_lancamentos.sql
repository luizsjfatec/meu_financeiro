-- Classificação em dois níveis e descrição opcional de lançamentos.
-- Aplicar manualmente ao banco; idempotente.
ALTER TABLE lancamentos
    ALTER COLUMN descricao DROP NOT NULL;
ALTER TABLE lancamentos
    DROP CONSTRAINT IF EXISTS lancamentos_descricao_check;
ALTER TABLE lancamentos
    ADD CONSTRAINT lancamentos_descricao_check
    CHECK (descricao IS NULL OR char_length(descricao) >= 1);
ALTER TABLE lancamentos
    DROP CONSTRAINT IF EXISTS lancamentos_descricao_manual_check;
ALTER TABLE lancamentos
    ADD CONSTRAINT lancamentos_descricao_manual_check
    CHECK (origem <> 'manual' OR descricao IS NULL OR char_length(descricao) <= 30);
ALTER TABLE eventos_cartao
    ADD COLUMN IF NOT EXISTS descricao TEXT,
    ADD COLUMN IF NOT EXISTS categoria_id BIGINT REFERENCES categorias (id) ON DELETE SET NULL;
ALTER TABLE eventos_cartao
    DROP CONSTRAINT IF EXISTS eventos_cartao_descricao_check;
ALTER TABLE eventos_cartao
    ADD CONSTRAINT eventos_cartao_descricao_check
    CHECK (descricao IS NULL OR char_length(descricao) BETWEEN 1 AND 30);

CREATE INDEX IF NOT EXISTS eventos_cartao_categoria_idx ON eventos_cartao (categoria_id);
