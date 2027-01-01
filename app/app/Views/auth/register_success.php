<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Conta criada</h1>
    <p>Enviamos um link de confirmação para <strong><?php echo e($email); ?></strong>.</p>
    <p>O acesso fica <strong>bloqueado</strong> até você abrir o link — ele vale por 24 horas e só pode ser usado uma vez.</p>
    <p><a href="/confirmacao/reenviar">Não recebeu? Reenviar confirmação</a></p>
    <p><a class="btn" href="/login">Ir para o login</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
