#!/usr/bin/env bash
# Cria o banco de teste descartável e aplica os SQL idempotentes 001–007.
# Rodar da RAIZ do repo, com o container db de pé:
#   ./app/tests/setup-test-db.sh
# O nome do banco é fixo (meu_financeiro_test) e o bootstrap do PHPUnit
# recusa rodar contra qualquer DB_NAME sem "test".
set -euo pipefail

DB_CONTAINER=meu_financeiro-db-1
TEST_DB=meu_financeiro_test

docker exec -i "$DB_CONTAINER" sh -c \
  'psql -U "$POSTGRES_USER" -d postgres -v ON_ERROR_STOP=1' <<SQL
SELECT 'CREATE DATABASE ${TEST_DB} OWNER "' || current_user || '"' WHERE NOT EXISTS (
  SELECT 1 FROM pg_database WHERE datname = '${TEST_DB}'
)\gexec
SQL

for sql in docs/sql/001_autenticacao.sql docs/sql/002_categorias.sql docs/sql/003_contas_movimentos.sql docs/sql/004_cartoes.sql docs/sql/005_eventos_cartao.sql docs/sql/006_classificacao_lancamentos.sql docs/sql/007_categoria_unica.sql; do
  echo "Aplicando $sql em $TEST_DB..."
  docker exec -i "$DB_CONTAINER" sh -c \
    'psql -U "$POSTGRES_USER" -d "'"$TEST_DB"'" -v ON_ERROR_STOP=1' < "$sql"
done

echo "Banco de teste pronto: $TEST_DB"
