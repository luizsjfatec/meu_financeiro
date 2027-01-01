<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Acesso bloqueado</h1>
    <p>Sua sessão expirou ou o token de segurança não foi válido. Recarregue a página e tente de novo.</p>
    <p><a class="btn" href="/">Voltar para o início</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
