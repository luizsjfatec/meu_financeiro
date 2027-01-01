<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Criar conta</h1>
    <p class="muted">Use e-mail e senha. Depois de criar, confirme seu e-mail pelo link enviado antes de entrar.</p>

    <form method="post" action="/cadastro" novalidate>
        <?php echo \App\Core\View::component('form/csrf'); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'nome', 'label' => 'Nome', 'type' => 'text',
            'value' => $old['nome'] ?? '', 'error' => $errors['nome'] ?? null,
            'autocomplete' => 'name', 'required' => true,
            'validityrule' => 'required',
        ]); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'email', 'label' => 'E-mail', 'type' => 'email',
            'value' => $old['email'] ?? '', 'error' => $errors['email'] ?? null,
            'autocomplete' => 'email', 'required' => true,
            'validityrule' => 'required',
        ]); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'senha', 'label' => 'Senha', 'type' => 'password',
            'error' => $errors['senha'] ?? null,
            'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8,
            'validityrule' => 'password',
        ]); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'confirmacao', 'label' => 'Confirmar senha', 'type' => 'password',
            'error' => $errors['confirmacao'] ?? null,
            'autocomplete' => 'new-password', 'required' => true,
            'validityrule' => 'confirmacao',
        ]); ?>
        <?php echo \App\Core\View::component('form/button', ['label' => 'Criar conta']); ?>
    </form>

    <?php if (!empty($googleConfigured)): ?>
        <p><?php echo \App\Core\View::component('google_button', ['href' => '/auth/google', 'label' => 'Continuar com o Google']); ?></p>
    <?php endif; ?>
    <p>Já tem conta? <a href="/login">Entrar</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
