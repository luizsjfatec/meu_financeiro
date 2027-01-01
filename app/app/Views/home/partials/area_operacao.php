<?php
// Conteúdo inicial do #area-operacao da home (acesso rápido).
// Também devolvido sozinho por GET /home em AJAX, para o botão "← Início"
// do painel de categorias voltar sem recarregar a página.
$botoes = [
    ['rotulo' => 'Novo Lançamento', 'descricao' => 'Registrar receita ou despesa', 'area' => '/lancamentos'],
    ['rotulo' => 'Importar Extrato', 'descricao' => 'Enviar extrato de uma conta', 'area' => '/importar-extrato'],
    ['rotulo' => 'Saldos', 'descricao' => 'Resumo de hoje, 30, 60 e 90 dias'],
    ['rotulo' => 'Fluxo de Caixa', 'descricao' => 'Dia a dia, passado e futuro'],
];
?>
<p class="muted">Acesso rápido.</p>
<p id="aviso-em-breve" class="notice" hidden></p>

<nav class="quick-grid" aria-label="Acesso rápido">
    <?php foreach ($botoes as $botao): ?>
        <?php if (!empty($botao['area'])): ?>
            <button type="button" class="quick-card" data-action="abrir-area" data-url="<?php echo e($botao['area']); ?>">
                <strong><?php echo e($botao['rotulo']); ?></strong>
                <span><?php echo e($botao['descricao']); ?></span>
            </button>
        <?php else: ?>
            <button type="button" class="quick-card" data-action="em-breve" data-label="<?php echo e($botao['rotulo']); ?>">
                <strong><?php echo e($botao['rotulo']); ?></strong>
                <span><?php echo e($botao['descricao']); ?></span>
            </button>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
