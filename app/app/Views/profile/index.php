<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <p><a href="/home">← Início</a></p>
    <h1>Meus dados</h1>

    <?php if (!empty($notice)): ?>
        <p class="notice"><?php echo e($notice); ?></p>
    <?php endif; ?>

    <section class="card">
        <h2>Conta</h2>
        <p><strong>Nome:</strong> <?php echo e($user['nome'] ?? ''); ?></p>
        <p><strong>E-mail de registro:</strong> <?php echo e($user['email'] ?? ''); ?>
            (<?php echo !empty($user['email_confirmado_em']) ? 'confirmado' : 'não confirmado'; ?>)</p>
        <p><strong>Métodos de acesso:</strong>
            <?php echo $temSenha ? 'e-mail e senha ✓' : 'e-mail e senha —'; ?>
            ·
            <?php echo $temGoogle ? 'Google ✓' : 'Google —'; ?>
        </p>
        <?php if (!empty($errors['google'])): ?>
            <p class="field-error"><?php echo e($errors['google']); ?></p>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2><?php echo $temSenha ? 'Alterar senha' : 'Definir senha'; ?></h2>
        <?php if (!$temSenha): ?>
            <p class="muted">Você entrou com o Google e ainda não tem senha. Defina uma para poder entrar também por e-mail e senha.</p>
        <?php endif; ?>
        <form method="post" action="/meus-dados/senha" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php if ($temSenha): ?>
                <?php echo \App\Core\View::component('form/input', [
                    'name' => 'senha_atual', 'label' => 'Senha atual', 'type' => 'password',
                    'error' => $errors['senha_atual'] ?? null,
                    'autocomplete' => 'current-password', 'required' => true,
                    'validityrule' => 'required',
                ]); ?>
            <?php endif; ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'nova_senha', 'label' => 'Nova senha', 'type' => 'password',
                'error' => $errors['nova_senha'] ?? null,
                'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8,
                'validityrule' => 'password',
            ]); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'confirmacao_senha', 'label' => 'Confirmar nova senha', 'type' => 'password',
                'error' => $errors['confirmacao_senha'] ?? null,
                'autocomplete' => 'new-password', 'required' => true,
                'validityrule' => 'confirmacao',
            ]); ?>
            <?php echo \App\Core\View::component('form/button', ['label' => $temSenha ? 'Alterar senha' : 'Definir senha']); ?>
        </form>
    </section>

    <section class="card">
        <h2>Trocar e-mail de registro</h2>
        <?php if ($temGoogle): ?>
            <p class="notice"><strong>Atenção:</strong> trocar o e-mail <strong>desvincula sua conta do Google</strong>. Você passará a entrar por e-mail e senha, e o novo e-mail precisa ser confirmado antes de entrar de novo.</p>
        <?php endif; ?>
        <form method="post" action="/meus-dados/email" novalidate>
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <?php echo \App\Core\View::component('form/input', [
                'name' => 'email_novo', 'label' => 'Novo e-mail', 'type' => 'email',
                'error' => $errors['email_novo'] ?? null,
                'autocomplete' => 'email', 'required' => true,
                'validityrule' => 'required',
            ]); ?>
            <?php if ($temSenha): ?>
                <?php echo \App\Core\View::component('form/input', [
                    'name' => 'senha_atual', 'label' => 'Senha atual', 'type' => 'password',
                    'error' => $errors['senha_atual'] ?? null,
                    'autocomplete' => 'current-password', 'required' => true,
                    'validityrule' => 'required',
                ]); ?>
            <?php else: ?>
                <p class="muted">Sem senha cadastrada: defina uma para concluir a troca de e-mail.</p>
                <?php echo \App\Core\View::component('form/input', [
                    'name' => 'nova_senha', 'label' => 'Nova senha', 'type' => 'password',
                    'error' => $errors['nova_senha'] ?? null,
                    'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8,
                    'validityrule' => 'password',
                ]); ?>
                <?php echo \App\Core\View::component('form/input', [
                    'name' => 'confirmacao_senha', 'label' => 'Confirmar nova senha', 'type' => 'password',
                    'error' => $errors['confirmacao_senha'] ?? null,
                    'autocomplete' => 'new-password', 'required' => true,
                    'validityrule' => 'confirmacao',
                ]); ?>
            <?php endif; ?>
            <?php echo \App\Core\View::component('form/button', ['label' => 'Trocar e-mail']); ?>
        </form>
    </section>

    <section class="card">
        <h2>Conta Google</h2>
        <?php if ($temGoogle): ?>
            <p>Sua conta está vinculada ao Google.</p>
            <?php if ($temSenha): ?>
                <form method="post" action="/meus-dados/desvincular-google">
                    <?php echo \App\Core\View::component('form/csrf'); ?>
                    <?php echo \App\Core\View::component('form/button', ['label' => 'Desvincular Google']); ?>
                </form>
            <?php else: ?>
                <p class="muted">Para desvincular, defina uma senha primeiro (acima) — assim você continua entrando por e-mail e senha.</p>
            <?php endif; ?>
        <?php elseif ($isGmail): ?>
            <p>Seu e-mail é @gmail.com: você pode vincular sua conta Google para entrar também com ele.</p>
            <p><?php echo \App\Core\View::component('google_button', ['href' => '/meus-dados/vincular-google', 'label' => 'Vincular conta Google']); ?></p>
        <?php else: ?>
            <p class="muted">O vínculo com o Google está disponível apenas para contas com e-mail @gmail.com.</p>
        <?php endif; ?>
    </section>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
