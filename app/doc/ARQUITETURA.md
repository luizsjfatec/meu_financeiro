# Arquitetura — app/

> Documento técnico. O planejamento humano está em `../../docs/PLANEJAMENTO.md`.

## Stack

- PHP 8.4 (Apache, `mod_php` ou FPM — definir no `container/`), PostgreSQL 16.
- Acesso ao banco: PDO + prepared statements. Sem ORM por enquanto.
- Configuração: variáveis de ambiente apenas (`.env` na raiz do repo, fora do versionamento).

## Estrutura prevista

```
app/
  public/    # DocumentRoot do Apache — único ponto de entrada web
  src/       # classes de domínio e acesso a dados
  config/   # leitura de env, conexão PDO
```

## Schema inicial (proposta — a confirmar)

```sql
-- categorias: id, nome (único), tipo ('receita' | 'despesa'), criado_em
-- lancamentos: id, data, descricao, valor_cents (inteiro, em centavos),
--             categoria_id (FK), criado_em, atualizado_em
```

Decisões: valores em **centavos (inteiro)** para evitar erro de ponto flutuante;
datas como `date` no banco.

## Convenções

- Nomes em português no domínio (lancamento, categoria); SQL em português também.
- Erros de banco não expõem detalhes ao usuário; log local apenas.
- Nenhuma credencial no código — conexão montada a partir de `DB_*` do ambiente.

## Pendente

- [ ] Confirmar schema e tipos exatos.
- [ ] Definir autenticação (sessão) e como proteger as rotas.
- [ ] Definir como rodar migrations (script SQL manual vs. ferramenta) — começar com SQL manual versionado em `app/doc/`.
