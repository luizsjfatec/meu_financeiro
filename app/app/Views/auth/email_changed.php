<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>E-mail alterado</h1>
    <p>Seu e-mail de registro agora é <strong><?php echo e($email); ?></strong>.</p>
    <p>Enviamos um link de confirmação para esse novo endereço. O acesso fica <strong>bloqueado</strong> até você confirmar — e, se sua conta estava vinculada ao Google, essa vinculação foi removida.</p>
    <p><a class="btn" href="/login">Ir para o login</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
