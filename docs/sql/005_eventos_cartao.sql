-- Eventos de cartão e parcelas previstas, vinculadas ao fluxo de caixa.
-- Idempotente: pode ser reaplicada.
ALTER TABLE lancamentos DROP CONSTRAINT IF EXISTS lancamentos_origem_check;
ALTER TABLE lancamentos ADD CONSTRAINT lancamentos_origem_check
    CHECK (origem IN ('manual', 'extrato', 'ajuste', 'previsao_cartao'));

CREATE TABLE IF NOT EXISTS eventos_cartao (
    id BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    cartao_id BIGINT NOT NULL REFERENCES cartoes (id) ON DELETE RESTRICT,
    data DATE NOT NULL,
    valor_centavos BIGINT NOT NULL CHECK (valor_centavos <> 0),
    quantidade_parcelas INTEGER NOT NULL CHECK (quantidade_parcelas BETWEEN 1 AND 120),
    criado_em TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS eventos_cartao_usuario_data_idx ON eventos_cartao (usuario_id, data);

CREATE TABLE IF NOT EXISTS parcelas_cartao_previstas (
    id BIGSERIAL PRIMARY KEY,
    evento_cartao_id BIGINT NOT NULL REFERENCES eventos_cartao (id) ON DELETE CASCADE,
    numero_parcela INTEGER NOT NULL CHECK (numero_parcela >= 1),
    vencimento DATE NOT NULL,
    valor_centavos BIGINT NOT NULL CHECK (valor_centavos <> 0),
    lancamento_id BIGINT NOT NULL UNIQUE REFERENCES lancamentos (id) ON DELETE CASCADE,
    UNIQUE (evento_cartao_id, numero_parcela)
);
CREATE INDEX IF NOT EXISTS parcelas_cartao_vencimento_idx ON parcelas_cartao_previstas (vencimento);
