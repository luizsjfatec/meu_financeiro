<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Recuperar senha</h1>
    <?php if (!empty($success)): ?>
        <p>Se este e-mail estiver cadastrado, enviamos um link para redefinir a senha. Verifique sua caixa de entrada.</p>
    <?php else: ?>
        <p>Informe seu e-mail e enviaremos um link de redefinição (válido por 1 hora, uso único).</p>
        <form method="post" action="/recuperar-senha" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'email', 'label' => 'E-mail', 'type' => 'email',
                'value' => $old['email'] ?? '', 'error' => $errors['email'] ?? null,
                'autocomplete' => 'email', 'required' => true,
                'validityrule' => 'required',
            ]); ?>
            <?php echo \App\Core\View::component('form/button', ['label' => 'Enviar link']); ?>
        </form>
    <?php endif; ?>
    <p><a href="/login">Voltar para o login</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
