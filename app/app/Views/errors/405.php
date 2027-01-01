<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Método não permitido</h1>
    <p>Este endereço não aceita esse tipo de acesso.</p>
    <p><a class="btn" href="/">Voltar para o início</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
