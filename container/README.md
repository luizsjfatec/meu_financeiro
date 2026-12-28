# container/ — AINDA NÃO CRIADO

Aqui vai o Docker só desta aplicação: Apache + PHP 8.4 + PostgreSQL (serviço `db`).

Planejado: `docker-compose.yml` + `Dockerfile` (base `php:8.4-apache`, extensão `pdo_pgsql`),
web em `localhost:8081`, Postgres em `localhost:5433`, código de `../app` montado em volume.
Variáveis vêm do `.env` na raiz — nunca hardcoded aqui.
