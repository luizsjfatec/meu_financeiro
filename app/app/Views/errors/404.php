<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Página não encontrada</h1>
    <p>O endereço que você buscou não existe.</p>
    <p><a class="btn" href="/">Voltar para o início</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
