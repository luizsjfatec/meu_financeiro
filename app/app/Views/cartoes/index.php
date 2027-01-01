<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('cartoes', 'painel', [
        'cartoes' => $cartoes,
        'contas' => $contas,
        'errors' => $errors,
        'old' => $old,
        'formulario' => $formulario ?? null,
        'aviso' => $aviso,
        'viaAjax' => false,
    ]); ?>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
