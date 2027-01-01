<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Redefinir senha</h1>
    <?php if (!empty($success)): ?>
        <p>Sua senha foi alterada. Agora você pode entrar com a nova senha.</p>
        <p><a class="btn" href="/login">Entrar</a></p>
    <?php else: ?>
        <?php if (!empty($errors['token'])): ?>
            <p class="field-error"><?php echo e($errors['token']); ?></p>
        <?php endif; ?>
        <form method="post" action="/redefinir-senha" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <input type="hidden" name="token" value="<?php echo e($token ?? ''); ?>">
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'senha', 'label' => 'Nova senha', 'type' => 'password',
                'error' => $errors['senha'] ?? null,
                'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8,
                'validityrule' => 'password',
            ]); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'confirmacao', 'label' => 'Confirmar nova senha', 'type' => 'password',
                'error' => $errors['confirmacao'] ?? null,
                'autocomplete' => 'new-password', 'required' => true,
                'validityrule' => 'confirmacao',
            ]); ?>
            <?php echo \App\Core\View::component('form/button', ['label' => 'Salvar nova senha']); ?>
        </form>
        <p><a href="/recuperar-senha">Pedir um novo link</a></p>
    <?php endif; ?>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
