# Tela de Lançamentos Históricos — Plano de execução

## Objetivo
Criar `/lancamentos` como consulta histórica de contas e cartões, reutilizando o formulário de lançamento existente, com filtros, quatro modos de visualização e edição de registros por duplo clique.

## Etapas

1. [x] **Consulta histórica e contrato de dados** — consultas protegidas por usuário para lançamentos de conta, eventos de cartão e parcelas previstas; filtros de período/categoria/fonte/ordem cobertos por testes.
2. [x] **Filtros e visualizações** — radiogroup Conta/Cartão, Todos por padrão, filtros de período/categoria, quatro modos de exibição e tabelas centralizadas responsivas.
3. [x] **Cadastro e edição contextual** — formulário abre/cancela, herda contexto da fonte sem alterar filtros; duplo clique abre edição e parcela de cartão atualiza evento pai com previsões regeneradas em transação.
4. [x] **Integração e validação** — rota, documentação, lint, testes unitários/integração e fluxo HTTP conferidos no container.

## Regras de aceite
- Seleções de conta/cartão iniciam em Todos; mudar dados do formulário não altera filtros do histórico.
- Cartão permite filtrar por registro ou vencimento.
- Período padrão: dia 1 do mês anterior até o último dia do próximo mês.
- Categoria começa sem filtro; subcategoria só aparece após categoria pai.
- Conta exibe entradas, saídas e saldo acumulado; cartão exibe campos de registro ou parcelas conforme modo.
- Resumos mensal por valor e por categoria respeitam fonte e período.
- Formulário abre/fecha por botão e duplo clique abre edição, inclusive parcela do cartão vinculando ao evento pai.
- Tabelas usam `w-auto m-auto`.
- Filtros na home atualizam apenas `#area-operacao` via AJAX; o formulário fica no topo, e colunas numéricas não mostram `R$` e alinham à direita.

## Validação executada
- Container PHP 8.4.29, banco `meu_financeiro_test`: 62 testes unitários / 230 assertions e 66 testes de integração / 415 assertions aprovados.
- `php -l` passou nos PHP alterados e `node --check app/public/js/App.js` passou.
- `GET /lancamentos` retornou 303 para `/login` sem sessão, confirmando resolução da rota protegida.
