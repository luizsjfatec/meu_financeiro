<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('contas', 'painel', [
        'contas' => $contas,
        'errors' => $errors,
        'old' => $old,
        'formulario' => $formulario,
        'importacoes' => $importacoes,
        'statusImportacao' => $statusImportacao ?? null,
        'statusPorConta' => $statusPorConta ?? [],
        'aviso' => $aviso,
        'viaAjax' => false,
    ]); ?>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
