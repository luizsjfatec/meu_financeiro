<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php if ($success): ?>
        <h1>E-mail confirmado</h1>
        <p>Pronto! Seu e-mail foi confirmado.</p>
    <?php else: ?>
        <h1>Link inválido ou expirado</h1>
        <p>Este link de confirmação não é válido ou já foi usado. Cadastre-se de novo ou entre normalmente — nesta fase o login não é bloqueado sem confirmação.</p>
    <?php endif; ?>
    <p><a class="btn" href="/home">Ir para o início</a> <a class="btn btn-secondary" href="/login">Entrar</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
