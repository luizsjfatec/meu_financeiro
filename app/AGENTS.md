# AGENTS.md — app/

Código PHP 8.4 da aplicação. Ler também o `../AGENTS.md` (raiz).

## Regras de codificação

- PHP 8.4, sem compatibilidade com 7.4. Preferir código simples e legível a truques.
- Banco: PostgreSQL via PDO (`pdo_pgsql`), sempre com prepared statements — nunca concatenar entrada do usuário em SQL.
- Configuração só por variáveis de ambiente (`.env` na raiz / ambiente do container). Nenhuma senha, host real de produção ou chave hardcoded — nem em comentários.
- Entrada de usuário: validar e sanitizar; saída: escapar (HTML/JS conforme o contexto).
- Estrutura inicial sugerida: `public/` (ponto de entrada web), `src/` (classes), `config/` (leitura de env). Ajustar conforme o desenho em `doc/`.

## Documentação técnica

Detalhes hard (schema do banco, decisões, convenções) vão em `app/doc/` — ver `doc/ARQUITETURA.md`.
O planejamento humano fica em `../docs/PLANEJAMENTO.md`; não duplicar as duas coisas.

## Validação

Antes de concluir qualquer tarefa aqui: rodar no container Docker (`../container/`) e confirmar
`php -l` nos arquivos alterados e a página/fluxo funcionando. Não afirmar "pronto" sem testar.
