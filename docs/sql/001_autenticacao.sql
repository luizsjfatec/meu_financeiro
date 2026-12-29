-- 001_autenticacao.sql — Identidade e autenticação (fase: registro/login)
--
-- Decisão registrada em app/doc/ARQUITETURA.md ("Schema inicial"):
-- identidade separada de credenciais (modelo do rascunho academia:
-- users + user_auth_providers + user_tokens), em vez de senha_hash /
-- google_subject direto em `usuarios`. Assim uma conta por e-mail/senha
-- e uma conta só Google cabem no mesmo modelo, e o vínculo futuro entre
-- os dois é um registro a mais em `credenciais`, não um redesenho.
--
-- Aplicar manualmente contra o serviço db do container (sem auto-migrate):
--   docker exec -i meu_financeiro-db-1 sh -c \
--     'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < docs/sql/001_autenticacao.sql
-- Idempotente: pode rodar de novo sem erro (IF NOT EXISTS).
-- Nenhuma credencial, senha ou token em texto claro neste arquivo.

CREATE TABLE IF NOT EXISTS usuarios (
    id                 BIGSERIAL PRIMARY KEY,
    nome               TEXT        NOT NULL,
    email              TEXT        NOT NULL,
    email_confirmado_em TIMESTAMPTZ,
    criado_em           TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em       TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- E-mail único sem distinção de maiúsculas/minúsculas: o código sempre
-- grava o e-mail normalizado (minúsculas, sem espaços nas pontas).
CREATE UNIQUE INDEX IF NOT EXISTS usuarios_email_lower_idx
    ON usuarios ((lower(email)));

CREATE TABLE IF NOT EXISTS credenciais (
    id            BIGSERIAL PRIMARY KEY,
    usuario_id    BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    -- 'local' = e-mail/senha; 'google' = OAuth 2.0 (preparado, sem credenciais ainda).
    provider      TEXT        NOT NULL CHECK (provider IN ('local', 'google')),
    senha_hash    TEXT,          -- só para provider = 'local'; password_hash()
    google_subject TEXT,         -- só para provider = 'google' (o "sub" do Google)
    criado_em     TIMESTAMPTZ NOT NULL DEFAULT now(),
    -- Invariantes: local tem senha e não tem subject; google tem subject e não tem senha.
    CONSTRAINT credenciais_tipo_valido CHECK (
        (provider = 'local'  AND senha_hash IS NOT NULL AND google_subject IS NULL)
        OR (provider = 'google' AND google_subject IS NOT NULL AND senha_hash IS NULL)
    )
);

-- Um registro local por usuário; subject do Google único globalmente.
CREATE UNIQUE INDEX IF NOT EXISTS credenciais_local_por_usuario_idx
    ON credenciais (usuario_id) WHERE provider = 'local';
CREATE UNIQUE INDEX IF NOT EXISTS credenciais_google_subject_idx
    ON credenciais (google_subject) WHERE google_subject IS NOT NULL;

CREATE TABLE IF NOT EXISTS tokens_verificacao (
    id         BIGSERIAL PRIMARY KEY,
    usuario_id BIGINT      NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    tipo       TEXT        NOT NULL CHECK (tipo IN ('confirmacao', 'reset_senha')),
    -- Só o hash (SHA-256) do token; o token em texto claro vive apenas
    -- no link enviado por e-mail, nunca no banco.
    token_hash TEXT        NOT NULL UNIQUE,
    expira_em  TIMESTAMPTZ NOT NULL,
    usado_em   TIMESTAMPTZ,
    criado_em  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS tokens_verificacao_usuario_idx
    ON tokens_verificacao (usuario_id);
