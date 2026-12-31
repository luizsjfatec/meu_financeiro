<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <?php \App\Core\View::partial('extratos', 'painel', [
        'contas' => $contas,
        'errors' => $errors,
        'old' => $old,
        'aviso' => $aviso,
        'viaAjax' => false,
    ]); ?>
</main>
<script src="/js/App.js" defer></script>
</body>
</html>
