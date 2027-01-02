# AGENTS.md — app/

Código PHP 8.4 da aplicação. Ler também o `../AGENTS.md` (raiz).

## Regras de codificação

- PHP 8.4, sem compatibilidade com 7.4. Preferir código simples e legível a truques.
- Banco: PostgreSQL via PDO (`pdo_pgsql`), sempre com prepared statements — nunca concatenar entrada do usuário em SQL.
- Configuração só por variáveis de ambiente (`.env` na raiz / ambiente do container). Nenhuma senha, host real de produção ou chave hardcoded — nem em comentários.
- Entrada de usuário: validar e sanitizar; saída: escapar (HTML/JS conforme o contexto).
- Estrutura adotada (ver `doc/ARQUITETURA.md`): `public/` (DocumentRoot —
  `index.php` front controller, `.htaccess`, `js/App.js`), `app/` (`Bootstrap.php`,
  `autoload.php`, `Core/`, `Controllers/`, `Services/`, `Repositories/`, `Views/`),
  `doc/`. Sem pasta `src/`/`config/` separada.
- Fluxo: `Router` (método + caminho) → `Controller` fino → `Service` (validação
  e regra de negócio; retorna `success`/`errors`/`old`) → `Repository` (PDO,
  prepared statements). Views via `Core\View::render()` (página),
  `::component()` (retorna string) e `::partial()` (fragmento em
  `Views/<modulo>/partials/`). Não usar funções que montam HTML por
  concatenação de strings nem `on*` inline.
- Front-end: um único `public/js/App.js` com listeners delegados e despacho
  por `data-*` (`data-action`/`data-group`, `data-form`, `data-validityrule`).
  Validação client-side é só UX — o Service valida de novo no servidor.
  CSS base mobile-first.
- Formulários renderizados dentro de `#area-operacao` devem ser tratados pelo
  `App.js` com `data-form` e atualizar somente essa área por AJAX; em GET, envie
  `X-Requested-With: XMLHttpRequest` para o controller devolver o partial. Não
  deixe filtros navegarem a página inteira, pois isso remove o cabeçalho e os
  menus da home.
- Sessão/CSRF: sessão no `Bootstrap` antes de qualquer saída; validar o token
  CSRF em todo POST e regenerar o id de sessão no login.
- Nomes de variáveis de ambiente deste projeto prevalecem: `DB_PASSWORD`,
  `APP_ENV` (não `DB_PASS`/`AMBIENTE` do rascunho `academia`).

## Documentação técnica

Detalhes hard (schema do banco, decisões, convenções) vão em `app/doc/` — ver `doc/ARQUITETURA.md`.
O planejamento humano fica em `../docs/PLANEJAMENTO.md`; não duplicar as duas coisas.

## Validação

Antes de concluir qualquer tarefa aqui: rodar no container Docker (`../container/`) e confirmar
`php -l` nos arquivos alterados e a página/fluxo funcionando. Não afirmar "pronto" sem testar.
