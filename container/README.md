# container/ — Docker desta aplicação (criado)

Apache + PHP 8.4 + PostgreSQL 16, seguindo o padrão do rascunho `academia`
(ver `../app/doc/ARQUITETURA.md` — estrutura, fluxo e `App.js`).

## Como subir

```sh
cp ../.env.example ../.env   # preencha LOCALMENTE (senha do banco, Google, Resend)
cd container
docker compose --env-file ../.env up --build
```

O `--env-file` é necessário: ele alimenta a interpolação do serviço `db`
(`DB_NAME`/`DB_USER`/`DB_PASSWORD`) e o `env_file` do serviço `web`. Sem ele,
o `db` sobe com credencial vazia e o `web` sem as variáveis do `.env`.

- Web: `http://localhost:8082` (8081 está ocupada localmente pelo Tabby;
  80/443/5432/8080 também ocupadas). Postgres no host: `localhost:5433`.
- `docker compose down` para parar (mantém os dados em `../db-data/postgres/`);
  para apagar o banco, apague o conteúdo de `../db-data/postgres/` à mão
  (não use `down -v`: não há volume nomeado para remover).

## Arquivos

- `Dockerfile` — `php:8.4-apache` (`mod_php`), compila `pdo_pgsql` e
  `curl` no build; `openssl` já vem na imagem base. `a2enmod rewrite`,
  vhost e `session.save_path` gravável por `www-data`. Nenhum valor de
  configuração/segredo embutido.
- `apache/000-default.conf` — DocumentRoot em `app/public` (`AllowOverride
  All`); o restante de `app/` fica `Require all denied`.
- `php/99-session.ini` — `session.save_path = /var/lib/php/sessions`.
- `docker-compose.yml` — serviços `web` e `db` (PostgreSQL 16), bind
  mounts `../app` em `/var/www/html/app` e `../db-data/postgres` em
  `/var/lib/postgresql/data` (subdiretório para o `initdb` aceitar a pasta).
  O `web`
  espera o `db` saudável (`pg_isready`). Sem auto-migrate na subida:
  migrations são SQL manual, aplicadas à mão contra o `db`.

## Decisões fixadas

- **Base `php:8.4-apache` (`mod_php`)** — não FPM/nginx: o app usa
  `.htaccess` (`mod_rewrite` habilitado, `AllowOverride All` em `public/`),
  `getenv()` e `$_SERVER['HTTPS']`. Código fora do DocumentRoot; montar
  `../app` em volume no container.
- **Extensões:** `pdo_pgsql` (obrigatória), `openssl`, `curl`. DNS precisa
  resolver dentro do container (validação de e-mail usa `checkdnsrr()`).
- **Env injetado no processo:** o código usa `getenv()` e **não** carrega
  `.env`. O compose injeta as variáveis do `.env` da raiz (`env_file`) no
  serviço web — nunca embutir valores no `Dockerfile` nem na imagem. Dentro
  da rede Docker, `DB_HOST=db` e `DB_PORT=5432` são fixados em
  `environment` (precedência sobre o `env_file`), pois a porta do host é
  5433. Demais nomes: `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_ENV=dev`,
  `APP_URL`.
- **Sessão:** `session.save_path` gravável por `www-data`. Em dev HTTP o
  cookie não é `secure` e `APP_ENV` deve ser `dev` (o app barra `prod` sem
  HTTPS); produção exige HTTPS real.
- **E-mail:** Resend via API HTTPS (decidido em 2026-12-28 — conta criada,
  teste de API ok, domínio configurado na Cloudflare). Sem SMTP, sem
  coletor local (Mailpit) e sem PHPMailer/Mailgun do rascunho. Envio usa
  `curl` + `RESEND_*` do `.env`; em dev a API envia e-mail real — testar só
  com o próprio endereço.
- **Composer:** só dev — PHPUnit 11 (`app/composer.json`,
  `require-dev`), instalado com `docker exec ... composer install` sobre
  o volume; `vendor/` e `composer.lock` fora do versionamento. O
  binário do Composer entra na imagem (`COPY --from=composer:2`), junto
  com a extensão `zip` (necessária para baixar pacotes). Resend segue
  como chamada REST via `curl`, sem SDK. Ver `app/tests/README.md`.

## Validação

- [x] `docker compose config` válido; imagem construída; `web` e `db` sobem.
- [x] `php -v` 8.4 e extensões `pdo_pgsql`, `curl`, `openssl` presentes;
      `session.save_path` gravável por `www-data`.
- [x] `curl http://localhost:8082` responde pelo Apache (com um
      `index.php` temporário, removido depois: 200 e `APP_ENV=dev` via
      `getenv()`; sem ele, 403 — `app/public/` ainda sem front controller)
      e PDO conecta ao `db` usando as variáveis do `.env`.
- [ ] `php -l` nos arquivos do app, quando houver código, e página/fluxo
      funcionando. Nunca expor `phpinfo()` no DocumentRoot.
