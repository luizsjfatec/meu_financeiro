<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Login com Google em preparação</h1>
    <p>O login com o Google ainda não foi ativado: falta configurar as credenciais no Google Cloud Console e concluir a implementação do fluxo OAuth. Por enquanto, use e-mail e senha.</p>
    <p><a class="btn" href="/cadastro">Criar conta</a> <a class="btn btn-secondary" href="/login">Entrar</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
