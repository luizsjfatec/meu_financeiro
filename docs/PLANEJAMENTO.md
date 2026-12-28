# Planejamento — meu_financeiro

> Versão inicial (rascunho para discussão). Atualizar conforme as decisões forem tomadas.
> Detalhes técnicos vivem em `../app/doc/ARQUITETURA.md`.

## O que é

Aplicação web pessoal para controlar as finanças do Luiz: registrar receitas e despesas,
acompanhar saldos e ter uma visão simples de para onde o dinheiro vai.

## Decisões já tomadas

- **Stack:** PHP 8.4 + Apache + PostgreSQL (nada de framework por enquanto — código simples, direto).
- **Onde roda:** Docker nesta máquina para desenvolver/testar; máquina B (`fitserver`, PHP 8.4) como
  ambiente de teste ocasional. A máquina local (PHP 7.4) não é usada para este projeto.
- **GitHub:** um único repositório público `luizsjfatec/meu_financeiro` contendo `app/` + `container/`
  + `docs/`. Nada de segredos versionados — tudo via variáveis de ambiente (ver `../AGENTS.md`).
- **Pastas:** `app/` (código), `container/` (Docker), `docs/` (este planejamento).

## Escopo inicial (a validar)

- [ ] Registrar receita/despesa: data, descrição, valor, categoria.
- [ ] Listar e filtrar lançamentos (por período e categoria).
- [ ] Saldo do período e resumo por categoria.
- [ ] Editar/excluir lançamento.
- [ ] Autenticação simples de um único usuário (definir como: sessão + senha? definir depois).

Fora do escopo inicial: múltiplos usuários, integração com banco, relatórios avançados, app mobile.

## To-do (ordem sugerida)

1. [ ] Criar o repo vazio no GitHub e fazer o primeiro push desta estrutura.
2. [ ] Montar o `container/` (Apache + PHP 8.4 + Postgres) e validar uma página "olá, mundo".
3. [ ] Definir o schema inicial do banco (tabelas: lançamentos, categorias) — em `app/doc/`.
4. [ ] CRUD básico de lançamentos + listagem.
5. [ ] Resumo de saldo e por categoria.
6. [ ] Testar na máquina B e decidir o deploy final.

## Pendente de decisão do usuário

- Categorias iniciais (fixas ou livres?) e se haverá subcategorias.
- Moeda/idioma de exibição (padrão: R$, pt-BR).
- Como tratar lançamentos recorrentes (por enquanto: fora do escopo).
- Autenticação: simples (login/senha) ou sem login (uso só local)?
