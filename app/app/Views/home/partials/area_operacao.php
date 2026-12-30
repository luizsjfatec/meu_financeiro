<?php
// Conteúdo inicial do #area-operacao da home (acesso rápido).
// Também devolvido sozinho por GET /home em AJAX, para o botão "← Início"
// do painel de categorias voltar sem recarregar a página.
$botoes = [
    ['Novo Lançamento', 'Registrar receita ou despesa'],
    ['Saldos', 'Resumo de hoje, 30, 60 e 90 dias'],
    ['Fluxo de Caixa', 'Dia a dia, passado e futuro'],
];
?>
<p class="muted">Acesso rápido — os destinos abaixo ainda são fictícios; as telas reais entram nas próximas fases.</p>
<p id="aviso-em-breve" class="notice" hidden></p>

<nav class="quick-grid" aria-label="Acesso rápido">
    <?php foreach ($botoes as [$rotulo, $descricao]): ?>
        <button type="button" class="quick-card" data-action="em-breve" data-label="<?php echo e($rotulo); ?>">
            <strong><?php echo e($rotulo); ?></strong>
            <span><?php echo e($descricao); ?></span>
        </button>
    <?php endforeach; ?>
</nav>
