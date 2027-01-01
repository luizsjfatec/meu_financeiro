<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <h1>Entrar</h1>

    <form method="post" action="/login" novalidate>
        <?php echo \App\Core\View::component('form/csrf'); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'email', 'label' => 'E-mail', 'type' => 'email',
            'value' => $old['email'] ?? '', 'error' => $errors['email'] ?? null,
            'autocomplete' => 'email', 'required' => true,
            'validityrule' => 'required',
        ]); ?>
        <?php echo \App\Core\View::component('form/input', [
            'name' => 'senha', 'label' => 'Senha', 'type' => 'password',
            'error' => $errors['senha'] ?? null,
            'autocomplete' => 'current-password', 'required' => true,
            'validityrule' => 'required',
        ]); ?>
        <?php echo \App\Core\View::component('form/button', ['label' => 'Entrar']); ?>
    </form>

    <?php if (!empty($googleConfigured)): ?>
        <p><?php echo \App\Core\View::component('google_button', ['href' => '/auth/google', 'label' => 'Entrar com o Google']); ?></p>
    <?php else: ?>
        <p class="muted">Login com o Google: em breve (preparado, aguardando credenciais).</p>
    <?php endif; ?>
    <p><a href="/recuperar-senha">Esqueci a senha</a> · <a href="/confirmacao/reenviar">Reenviar confirmação de e-mail</a></p>
    <p>Não tem conta? <a href="/cadastro">Criar conta</a></p>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
