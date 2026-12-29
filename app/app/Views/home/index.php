<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <header class="topbar">
        <div class="greeting"><img class="logo-small" src="/img/logo_small.png" alt="" aria-hidden="true" width="32" height="32"> <h1>Olá, <?php echo e($user['nome'] ?? ''); ?></h1></div>
        <p><a href="/meus-dados">Meus dados</a></p>
        <form method="post" action="/sair">
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php echo \App\Core\View::component('form/button', ['label' => 'Sair', 'type' => 'submit']); ?>
        </form>
    </header>

    <p class="muted">Acesso rápido — os destinos abaixo ainda são fictícios; as telas reais entram nas próximas fases.</p>
    <p id="aviso-em-breve" class="notice" hidden></p>

    <nav class="quick-grid" aria-label="Acesso rápido">
        <?php
        $botoes = [
            ['Novo lançamento', 'Registrar receita ou despesa'],
            ['Lançamentos', 'Ver e filtrar o que já foi lançado'],
            ['Saldo do mês', 'Resumo do período atual'],
            ['Contas', 'Contas bancárias e saldos'],
            ['Cartões', 'Cartões e previsão de faturas'],
            ['Categorias', 'Categorias em 2 níveis'],
            ['Fluxo de caixa', 'Passado e futuro'],
            ['Recorrentes', 'Receitas e despesas recorrentes'],
        ];
        foreach ($botoes as [$rotulo, $descricao]):
        ?>
            <button type="button" class="quick-card" data-action="em-breve" data-label="<?php echo e($rotulo); ?>">
                <strong><?php echo e($rotulo); ?></strong>
                <span><?php echo e($descricao); ?></span>
            </button>
        <?php endforeach; ?>
    </nav>
</main>
<script src="/js/App.js" defer></script>
</body>
</html>
