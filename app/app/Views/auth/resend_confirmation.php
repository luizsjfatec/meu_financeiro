<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Reenviar confirmação</h1>
    <?php if (!empty($success)): ?>
        <p>Se este e-mail estiver cadastrado e ainda não confirmado, enviamos um novo link de confirmação.</p>
    <?php else: ?>
        <form method="post" action="/confirmacao/reenviar" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'email', 'label' => 'E-mail', 'type' => 'email',
                'value' => $old['email'] ?? '', 'error' => $errors['email'] ?? null,
                'autocomplete' => 'email', 'required' => true,
                'validityrule' => 'required',
            ]); ?>
            <?php echo \App\Core\View::component('form/button', ['label' => 'Reenviar confirmação']); ?>
        </form>
    <?php endif; ?>
    <p><a href="/login">Voltar para o login</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
