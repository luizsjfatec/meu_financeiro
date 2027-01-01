# Importar Extrato — Tela Específica Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Criar a tela `/importar-extrato` (listbox de contas + upload) reutilizando `ImportacaoExtratoService::importar()`, com acesso rápido na home, menu desktop Lançamentos e menu mobile, e estado vazio com botão para `/contas` quando não há contas.

**Architecture:** Novo `ImportacaoExtratoController` seguindo o padrão `ContaController`/`CategoriaController` (AJAX → partial em `Views/extratos/partials/painel.php`; acesso direto → página completa `Views/extratos/index.php`). O POST valida `conta_id` contra a lista do usuário e delega o upload ao service existente — nenhuma regra de parse/dedup/ajuste é duplicada. A importação dentro de `contas/partials/painel.php` (edição) permanece intacta.

**Tech Stack:** PHP 8.4, PostgreSQL via PDO, `App.js` único com despacho `data-*`, CSS mobile-first em `public/css/app.css`, PHPUnit (suíte `unitario`, sem banco).

**Spec:** Pedido do usuário (2026-12-31): tela específica de importação de extratos, mesmo processo da tela de cadastro de contas, sem exibir dados completos da conta — apenas listbox para selecionar a conta bancária e a função de importar; acessível por botão de acesso rápido na home, pelo menu Lançamentos (desktop) e pela seção de Lançamentos do menu mobile; sem contas cadastradas, informar ao usuário e oferecer botão para a tela de cadastro de contas.

## Global Constraints

- PHP 8.4, prepared statements, saída escapada com `e()`; CSRF já é validado globalmente no `Router` para todo POST — o formulário inclui o componente `form/csrf`.
- Controller fino → Service → Repository; o controller novo só valida a seleção e delega; `ImportacaoExtratoService::importar()` não muda.
- Rota: `GET /importar-extrato` e `POST /importar-extrato` (mesma URL para GET/POST, como `/contas` e `/categorias`).
- Sem contas: nenhum formulário é renderizado; a mensagem de estado vazio e o botão para `/contas` aparecem tanto via AJAX quanto em acesso direto.
- Validação no servidor: `conta_id` ausente/≤0 → erro `conta_id` "Selecione uma conta."; `conta_id` não pertencente ao usuário → "Conta não encontrada."; arquivo ausente/inválido → erro do service preservado, com a conta selecionada preservada (`old['conta_id']`).
- Nenhuma informação sensível em arquivos versionados; commits em português, um tema por commit; não fazer push sem pedido.

## Review Focus

- Usuário sem contas faz POST direto (URL digitada) — deve receber o estado vazio, não um erro de conta/arquivo.
- Usuário escolhe conta e envia arquivo inválido — a tela volta com erro de `arquivo` e a conta escolhida ainda selecionada (não reseta para a primeira opção).
- Usuário tenta importar para conta de outro usuário (id adulterado) — "Conta não encontrada.", sem tocar no arquivo.
- Acesso direto `/importar-extrato` (sem AJAX) renderiza página completa com o mesmo formulário e estado vazio.
- A listbox mostra só `id` + `apelido` — descrição, tipo, saldo e data de início nunca aparecem nesta tela.

---

### Task 1: Teste de contrato do painel de importar extrato

**Files:**
- Create: `app/tests/Unit/ImportarExtratoPainelTest.php`
- Test: `app/tests/Unit/ImportarExtratoPainelTest.php`

**Interfaces:**
- Consumes: `App\Core\View::partial('extratos', 'painel', $dados)` com props `contas` (`list<array{id:int, apelido:string}>`), `errors`, `old`, `aviso`, `viaAjax`.
- Produces: contrato HTML que as Tasks 2–3 devem satisfazer.

- [ ] **Step 1: Escrever o teste**

```php
<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use PHPUnit\Framework\TestCase;

final class ImportarExtratoPainelTest extends TestCase
{
    private function renderPainel(array $contas = [], array $old = [], array $errors = [], bool $viaAjax = true): string
    {
        ob_start();
        View::partial('extratos', 'painel', [
            'contas' => $contas,
            'errors' => $errors,
            'old' => $old,
            'aviso' => null,
            'viaAjax' => $viaAjax,
        ]);
        return (string) ob_get_clean();
    }

    public function testSemContasMostraMensagemEbotaoParaContasSemFormulario(): void
    {
        $html = $this->renderPainel();
        $this->assertStringContainsString('Nenhuma conta cadastrada', $html);
        $this->assertStringContainsString('data-url="/contas"', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function testSemContasEmAcessoDiretoUsaLinkParaContas(): void
    {
        $html = $this->renderPainel([], [], [], false);
        $this->assertStringContainsString('href="/contas"', $html);
        $this->assertStringNotContainsString('data-action="abrir-area" data-url="/contas"', $html);
    }

    public function testComContasRenderizaListboxComApenasApelidoEUpload(): void
    {
        $html = $this->renderPainel([
            ['id' => 21, 'apelido' => 'Corrente', 'descricao' => 'Principal', 'tipo' => 'ContaCorrente', 'saldo_atual_centavos' => 1000, 'data_inicio' => '2026-01-01'],
            ['id' => 22, 'apelido' => 'Reserva', 'descricao' => null, 'tipo' => 'Investimento', 'saldo_atual_centavos' => 0, 'data_inicio' => null],
        ]);
        $this->assertStringContainsString('name="conta_id"', $html);
        $this->assertStringContainsString('<option value="21"', $html);
        $this->assertStringContainsString('>Corrente<', $html);
        $this->assertStringContainsString('name="arquivo"', $html);
        $this->assertStringContainsString('accept=".csv,.txt,.xlsx,.ofx,.pdf"', $html);
        $this->assertStringContainsString('data-form="importar-extrato"', $html);
        $this->assertStringContainsString('action="/importar-extrato"', $html);
        // Sem dados completos da conta.
        $this->assertStringNotContainsString('Principal', $html);
        $this->assertStringNotContainsString('ContaCorrente', $html);
        $this->assertStringNotContainsString('10,00', $html);
    }

    public function testPreservaContaSelecionadaEmCasoDeErro(): void
    {
        $html = $this->renderPainel(
            [['id' => 21, 'apelido' => 'Corrente'], ['id' => 22, 'apelido' => 'Reserva']],
            ['conta_id' => 22],
            ['arquivo' => 'Escolha um arquivo de extrato.']
        );
        $this->assertStringContainsString('<option value="22" selected', $html);
        $this->assertStringContainsString('Escolha um arquivo de extrato.', $html);
    }
}
```

- [ ] **Step 2: Rodar o teste e confirmar a falha**

Run (dentro do container, com banco de teste): `docker exec -e DB_NAME=meu_financeiro_test meu_financeiro-web-1 php vendor/bin/phpunit --testsuite unitario --filter ImportarExtratoPainelTest`
Expected: FAIL — `Partial não encontrado: extratos/painel`.

### Task 2: Painel + página completa de importar extrato

**Files:**
- Create: `app/app/Views/extratos/partials/painel.php`
- Create: `app/app/Views/extratos/index.php`
- Test: `app/tests/Unit/ImportarExtratoPainelTest.php` (Task 1)

**Interfaces:**
- Consumes: props acima; componente `form/csrf`; helper `e()`.
- Produces: partial renderizável via `View::partial('extratos', 'painel', ...)` e página completa via `View::render('extratos/index', ...)`.

- [ ] **Step 1: Criar o partial**

Estrutura (seguir o estilo de `contas/partials/painel.php`): link de volta (AJAX: botão `data-action="abrir-area" data-url="/home"`; direto: `<a href="/home">`); `<h2>Importar extrato</h2>`; `aviso` em `.notice` `role="status"`; `errors` em `.notice` `role="alert"`. Se `contas === []`: mensagem "Nenhuma conta cadastrada ainda. Cadastre uma conta para importar extratos." + botão "Cadastrar conta" para `/contas` (AJAX: botão `data-action="abrir-area" data-url="/contas"`; direto: `<a class="btn" href="/contas">`). Senão: formulário `class="importar-extrato-form card"`, `method="post"`, `action="/importar-extrato"`, `enctype="multipart/form-data"`, `data-form="importar-extrato"`, `novalidate`, com CSRF; campo `select id="conta_id" name="conta_id" required` com `<option value="">Selecione a conta</option>` seguida de uma opção por conta (`value` = id, texto = `apelido` apenas, `selected` quando `(int) ($old['conta_id'] ?? 0) === (int) $conta['id']`); erro `conta_id` em `.field-error`; texto de ajuda idêntico ao fieldset de `contas/partials/painel.php` (comece pela data mais antiga, máximo de 1 ano, vários extratos em qualquer ordem, duplicados ignorados); campo `arquivo` (`accept=".csv,.txt,.xlsx,.ofx,.pdf"`, erro `arquivo`); botão submit "Importar extrato".

- [ ] **Step 2: Criar a página completa**

```php
<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('extratos', 'painel', [
        'contas' => $contas,
        'errors' => $errors,
        'old' => $old,
        'aviso' => $aviso,
        'viaAjax' => false,
    ]); ?>
</main>
<script src="/js/App.js" defer></script>
</body>
</html>
```

- [ ] **Step 3: Rodar o teste da Task 1**

Run: mesmo comando da Task 1, Step 2.
Expected: PASS (4 testes).

- [ ] **Step 4: Commit**

```bash
git add app/app/Views/extratos app/tests/Unit/ImportarExtratoPainelTest.php
git commit -m "Tela de importar extrato: painel e página completa"
```

### Task 3: Controller + rota

**Files:**
- Create: `app/app/Controllers/ImportacaoExtratoController.php`
- Modify: `app/public/index.php` (registrar `GET`/`POST /importar-extrato` após o bloco de contas)

**Interfaces:**
- Consumes: `ContaService::listar(int): list<array>`; `ImportacaoExtratoService::importar(int, int, array): array{success, errors, old, aviso}`.
- Produces: `index()` e `importar()`; resposta AJAX = partial, direta = `extratos/index` com `title` "Importar Extrato — meu_financeiro".

- [ ] **Step 1: Criar o controller**

Copiar o esqueleto de `ContaController` (`isAjax`, `exigirAutenticacao`, `responder` com defaults `contas`/`errors`/`old`/`aviso`/`viaAjax`). `importar()`: autenticar; listar contas do usuário; se lista vazia → `responder()` (estado vazio, sem importar). Senão ler `conta_id` de `$_POST`: ausente/≤0 → `responder(['errors' => ['conta_id' => 'Selecione uma conta.'], 'old' => ['conta_id' => $contaId]])`. Se id não está na lista → `responder(['errors' => ['conta_id' => 'Conta não encontrada.'], 'old' => ['conta_id' => $contaId]])`. Senão delegar a `ImportacaoExtratoService::importar()` com `$_FILES['arquivo'] ?? []`; em sucesso `responder(['aviso' => $result['aviso']])`; em falha normalizar `old` para `['conta_id' => $contaId]` (o service devolve `old['id']`) e passar `errors`.

- [ ] **Step 2: Registrar as rotas**

Após o bloco `// Contas bancárias` em `app/public/index.php`:

```php
// Importar extrato (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa)
$router->get('/importar-extrato', [ImportacaoExtratoController::class, 'index']);
$router->post('/importar-extrato', [ImportacaoExtratoController::class, 'importar']);
```

e importar a classe no `use` junto aos demais controllers.

- [ ] **Step 3: Validar sintaxe**

Run: `docker exec meu_financeiro-web-1 php -l /var/www/html/app/app/Controllers/ImportacaoExtratoController.php && docker exec meu_financeiro-web-1 php -l /var/www/html/app/public/index.php`
Expected: `No syntax errors detected` nos dois.

- [ ] **Step 4: Commit**

```bash
git add app/app/Controllers/ImportacaoExtratoController.php app/public/index.php
git commit -m "Importar extrato: controller e rota /importar-extrato"
```

### Task 4: Acessos — home, menu desktop e menu mobile

**Files:**
- Modify: `app/app/Views/home/index.php` (adicionar item `Importar Extrato` com `area => '/importar-extrato'` nos `children` de `Lançamentos` do `$menuDesktop` e item `area => '/importar-extrato'` no `$menuMobile` entre `Novo Lançamento` e `Lançamentos/Histórico`)
- Modify: `app/app/Views/home/partials/area_operacao.php` (quarto cartão de acesso rápido real)

**Interfaces:**
- Consumes: os loops existentes já tratam `area` (botão `data-action="abrir-area"`); nenhum JS novo.
- Produces: três pontos de entrada que carregam `/importar-extrato` via `loadArea`.

- [ ] **Step 1: Editar os menus em `home/index.php`**

`$menuDesktop`: em `Lançamentos`, após `['label' => 'Novo', 'fake' => true]`, inserir `['label' => 'Importar Extrato', 'area' => '/importar-extrato']`. `$menuMobile`: após `['label' => 'Novo Lançamento', 'fake' => true]`, inserir `['label' => 'Importar Extrato', 'area' => '/importar-extrato']`.

- [ ] **Step 2: Editar o acesso rápido**

Trocar `$botoes` por entradas com chave opcional `area`:

```php
$botoes = [
    ['rotulo' => 'Novo Lançamento', 'descricao' => 'Registrar receita ou despesa'],
    ['rotulo' => 'Importar Extrato', 'descricao' => 'Enviar extrato de uma conta', 'area' => '/importar-extrato'],
    ['rotulo' => 'Saldos', 'descricao' => 'Resumo de hoje, 30, 60 e 90 dias'],
    ['rotulo' => 'Fluxo de Caixa', 'descricao' => 'Dia a dia, passado e futuro'],
];
```

No loop, se `!empty($botao['area'])` renderizar botão `data-action="abrir-area"` com `data-url`, senão manter `data-action="em-breve"`. Ajustar o texto introdutório para não afirmar que todos os destinos são fictícios (ex.: remover a frase "os destinos abaixo ainda são fictícios").

- [ ] **Step 3: Commit**

```bash
git add app/app/Views/home/index.php app/app/Views/home/partials/area_operacao.php
git commit -m "Importar extrato: acesso rápido, menu desktop e menu mobile"
```

### Task 5: Envio do formulário + CSS mínimo

**Files:**
- Modify: `app/public/js/App.js` (adicionar `'importar-extrato': (form) => App.submitAreaForm(form)` em `submitHandlers`)
- Modify: `app/public/css/app.css` (regra de `select` para `.importar-extrato-form`, espelhando `.conta-form select`)

**Interfaces:**
- Consumes: `submitAreaForm` já faz `fetch` com `FormData` e `replaceArea` — funciona para o partial novo sem alteração de lógica.

- [ ] **Step 1: Registrar o handler**

Adicionar a linha em `submitHandlers`, junto de `conta-editar`.

- [ ] **Step 2: Adicionar o CSS**

```css
.importar-extrato-form select {
    width: 100%; padding: 0.65rem 0.75rem; border: 1px solid var(--border);
    border-radius: 0.5rem; font: inherit; background: #fff;
}
```

- [ ] **Step 3: Commit**

```bash
git add app/public/js/App.js app/public/css/app.css
git commit -m "Importar extrato: envio do formulário e estilo do listbox"
```

### Task 6: Verificação no container

**Files:** nenhum (apenas validação).

- [ ] **Step 1: `php -l` em todos os arquivos alterados/criados**

Run: `for f in app/app/Controllers/ImportacaoExtratoController.php app/app/Views/extratos/index.php app/app/Views/extratos/partials/painel.php app/app/Views/home/index.php app/app/Views/home/partials/area_operacao.php app/public/index.php app/tests/Unit/ImportarExtratoPainelTest.php; do docker exec meu_financeiro-web-1 php -l /var/www/html/$f || exit 1; done`
Expected: `No syntax errors detected` em todos.

- [ ] **Step 2: Suíte unitária completa**

Run: `docker exec -e DB_NAME=meu_financeiro_test meu_financeiro-web-1 php vendor/bin/phpunit --testsuite unitario`
Expected: OK, sem falhas (inclui `ImportarExtratoPainelTest` e `ContasPainelTest`).

- [ ] **Step 3: Fluxo HTTP real na home (8082)**

Com usuário de teste logado: `GET /home` contém o cartão "Importar Extrato" com `data-url="/importar-extrato"` e os itens nos menus; `GET /importar-extrato` (sem AJAX) responde 200 com a página completa; `GET /importar-extrato` com `X-Requested-With: XMLHttpRequest` responde só o partial; sem contas, o partial contém a mensagem e o botão para `/contas` e nenhum `<form`; com conta, `POST /importar-extrato` com CSRF e um CSV válido lança os movimentos (contar linhas em `lancamentos` antes/depois) e a resposta traz o aviso de importação; `POST` sem `conta_id` volta com erro "Selecione uma conta." e sem erro de arquivo.
Expected: todos os casos acima confirmados com evidência de saída.

- [ ] **Step 4: Confirmar que nada de sensível entrou no diff**

Run: `git status --short && git diff --stat`
Expected: só os arquivos das Tasks 1–5; nenhum segredo, `.env` ou arquivo de `secrets/`.
