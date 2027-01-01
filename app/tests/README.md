# Testes — PHPUnit (integração primeiro)

Suítes que congelam o comportamento já validado, para que alterações
futuras quebrem de forma visível (e uma quebra deliberada/arquitetural
exija refazer o recurso). Runner: PHPUnit 11 (`app/composer.json`,
dev-dependency). Os testes rodam **dentro do container web** contra um
Postgres **de teste descartável** — nunca contra o banco de dev.

## Como rodar

```sh
# 1. Container de pé e dependências instaladas (uma vez; o vendor/ fica
#    no volume e é ignorado pelo git)
cd container && docker compose --env-file ../.env up --build
docker exec -w /var/www/html/app meu_financeiro-web-1 composer install

# 2. Banco de teste (da raiz do repo; idempotente — cria
#    meu_financeiro_test e aplica docs/sql/001 a 007)
./app/tests/setup-test-db.sh

# 3. Rodar a suíte
docker exec -e DB_NAME=meu_financeiro_test -w /var/www/html/app \
    meu_financeiro-web-1 php vendor/bin/phpunit
# Suítes individuais: --testsuite unitario | --testsuite integracao
```

O `bootstrap.php` **aborta** se `DB_NAME` não contiver "test" (a guarda
que impede rodar a suíte no banco real). `RESEND_*` e
`GOOGLE_OAUTH_*` são forçados a placeholder no bootstrap, então nenhum
e-mail real é enviado e nenhum OAuth real é tentado.

## Estrutura

- `tests/Unit/` — lógica sem banco: `Moeda` (parse do valor formatado pela máscara), `View::escape`/componentes e versionamento MD5 de JS/CSS,
  `GoogleAuthService` (state de uso único, `isGmailEmail`, rejeitos
  estruturais de `verifyIdToken`), `Auth` (CSRF), `ExtratoParser`
  (CSV/TXT/OFX/XLSX/PDF), o cálculo puro de status de importação
  (`ImportacaoExtratoStatusTest`: último registro e lacunas de período)
  e os contratos HTML dos painéis (`CategoriasPainelTest`,
  `ContasPainelTest`, `ImportarExtratoPainelTest`, `LancamentoPainelTest`:
  contratos HTML que o `App.js` depende; comportamento CSS/JS é verificado
  à parte, não pelo PHPUnit).
- `tests/Integration/` — Services contra o Postgres real
  (`TestCaseBase` limpa as tabelas com `TRUNCATE ... RESTART IDENTITY
  CASCADE` antes de cada caso): `CategoriaService` (códigos
  `01`/`01.01`, unicidade por escopo, limite 99, troca de `ordem`,
  isolamento por usuário), o núcleo de `AuthService` (cadastro,
  confirmação bloqueante, reset, fusão Google, "Meus dados"),
  `ContaService` (CRUD, base manual, saldo calculado) e
  `ImportacaoExtratoService` (parse → dedup → ajuste de gap) e
  `LancamentoService` (movimento manual, descrição/classificação, previsão
  de cartões, fechamento e rateio exato).
- `tests/setup-test-db.sh` — cria o banco de teste e aplica os SQL.

## Por que integração primeiro (e não unit com mocks)

`AuthService`/`CategoriaService` instanciam os Repositories direto e
estes abrem `Database::connection()` (singleton) no construtor — não há
seam para fakes sem um refactor de injeção de dependência. Até lá, os
testes exercitam Service + Repository + SQL real, que é onde as regras
já validadas moram. Um refactor de DI, se vier, deve manter esta suíte
verde (ou reescrevê-la deliberadamente, registrando a decisão).
