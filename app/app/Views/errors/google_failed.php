<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Não foi possível concluir com o Google</h1>
    <p><?php echo htmlspecialchars($message ?? 'Ocorreu um erro inesperado. Tente novamente ou use e-mail e senha.', ENT_QUOTES, 'UTF-8'); ?></p>
    <p><a class="btn" href="/login">Entrar com e-mail e senha</a> <a class="btn btn-secondary" href="/meus-dados">Meus dados</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
