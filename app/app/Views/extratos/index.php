<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('extratos', 'painel', [
        'contas' => $contas,
        'errors' => $errors,
        'old' => $old,
        'aviso' => $aviso,
        'viaAjax' => false,
        'statusPorConta' => $statusPorConta ?? [],
    ]); ?>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
