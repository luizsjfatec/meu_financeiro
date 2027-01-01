<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container"><?php \App\Core\View::partial('lancamentos', 'painel', get_defined_vars()); ?></main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body></html>
