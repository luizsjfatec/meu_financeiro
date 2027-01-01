<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('categorias', 'painel', [
        'arvore' => $arvore,
        'errors' => $errors,
        'old' => $old,
        'formulario' => $formulario,
        'viaAjax' => false,
    ]); ?>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
