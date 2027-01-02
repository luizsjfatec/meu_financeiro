# meu_financeiro

Controle financeiro pessoal — PHP 8.4 + Apache + PostgreSQL, mobile-first.

## Estado atual (01/01/2027)

Autenticação, cadastros, importação de extratos e registro de lançamentos
implementados e validados no container:

- Cadastro e login por e-mail/senha, com confirmação de e-mail bloqueante,
  recuperação de senha e integração de e-mail via Resend.
- Login com Google OAuth 2.0, verificação local do `id_token` e fusão de
  contas; tela “Meus dados” para senha, e-mail e vínculo Google.
- Categorias por usuário em dois níveis (`/categorias`), organizadas por
  ordem, para receitas e despesas.
- Contas bancárias (`/contas`), saldo calculado e importação de extratos
  CSV, TXT, OFX, XLSX e PDF com texto. Importações são deduplicadas por
  chave independente do formato (data + valor + descrição normalizada),
  conferem os saldos inicial/final informados no arquivo e podem gerar
  ajustes de saldo para períodos sem cobertura.
- Tela `/importar-extrato`, ligada à edição de contas, ao acesso rápido e aos
  menus desktop e mobile. Mostra último período importado e lacunas entre
  importações.
- Registro de lançamentos em `/lancamentos`, também disponível pelo acesso
  rápido da home e pelo menu Lançamentos. Data padrão hoje, sem datas futuras;
  a tela preserva a data após salvar. Em conta, receita/despesa é escolhida
  separadamente. O valor aceita dígitos e formata centavos automaticamente
  (`123456` → `1.234,56`).
- Histórico em `/lancamentos` com filtros de Conta/Cartão, período, categoria
  e quatro modos de consulta. A seleção de filtros atualiza somente a área de
  operação da home por AJAX; o cabeçalho e os menus permanecem visíveis. O
  formulário abre no topo sob demanda, e duplo clique numa linha diária abre
  edição. Valores nas tabelas usam alinhamento à direita e números pt-BR sem
  o prefixo `R$`.
- Lançamentos têm descrição opcional de até 30 caracteres e classificação
  opcional. Os seletores de categoria principal e subcategoria respeitam a
  ordem cadastrada; um único `categoria_id` guarda a opção escolhida e o pai
  pode ser recuperado por `categorias.parent_id`.
- Compras de cartão são sempre despesas. O evento guarda a compra e sua
  categoria; cada parcela prevista alimenta o fluxo de caixa na conta
  vinculada ao cartão, na data prevista de pagamento e sob `Cartões / Fatura
  Agrupada`. Centavos restantes são distribuídos nas primeiras parcelas.
- Formulários adaptam-se a mobile e desktop. `App.js` e `app.css` são
  versionados nas páginas pelo MD5 do conteúdo para recarregar quando mudam.

As migrations SQL `001` a `007` vivem em `docs/sql/`. São aplicadas
manualmente no banco de desenvolvimento, sem auto-migrate. O setup do banco
de teste aplica a sequência completa.

## Estrutura

- `app/` — aplicação PHP sem framework; arquitetura em `app/doc/ARQUITETURA.md`.
- `container/` — Docker com Apache, PHP 8.4 e PostgreSQL 16; veja
  `container/README.md`.
- `docs/` — planejamento humano em `docs/PLANEJAMENTO.md` e migrations SQL.

## Rodando localmente

```bash
cp .env.example .env   # preencha localmente; .env não é versionado
cd container
docker compose --env-file ../.env up --build
```

- Web: http://localhost:8082
- PostgreSQL no host: `5433`
- `--env-file` alimenta o serviço `db` e o ambiente do `web`.

## Testes

Com os containers ativos, da raiz do repositório:

```bash
./app/tests/setup-test-db.sh
docker exec -e DB_NAME=meu_financeiro_test -w /var/www/html/app \
    meu_financeiro-web-1 php vendor/bin/phpunit
```

O PHPUnit roda no container PHP 8.4 contra `meu_financeiro_test`; o bootstrap
recusa qualquer banco cujo nome não contenha `test`.

## Próximos passos

1. Excluir lançamentos existentes.
2. Relatórios de saldos, fluxo de caixa e faturas conciliadas com importações.
3. Recorrências e simulações de previsão.
4. Validar em aparelho/tela pequena e na máquina B; decidir deploy e URL
   pública.

Detalhes de produto e itens pendentes estão em `docs/PLANEJAMENTO.md`.

## Regras

- Nenhum segredo versionado; tudo configurável vem do ambiente.
- Validar no container antes de reportar alterações prontas.
- Commits em português; commit e push só quando solicitados.

Instruções do projeto: `AGENTS.md`.
