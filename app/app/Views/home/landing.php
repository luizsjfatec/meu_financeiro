<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <header class="hero">
        <img class="hero-logo" src="/img/logo_400x400.jpg" alt="Logotipo do meu_financeiro" width="160" height="160">
        <h1>meu_financeiro</h1>
        <p>Controle financeiro pessoal: receitas, despesas, saldos e previsão — simples, no seu celular ou no computador.</p>
    </header>

    <section class="card">
        <h2>Comece agora</h2>
        <p>Crie sua conta com e-mail e senha, ou entre com a sua conta.</p>
        <p class="actions">
            <a class="btn" href="/cadastro">Criar conta</a>
            <a class="btn btn-secondary" href="/login">Entrar</a>
        </p>
        <?php if (!empty($googleConfigured)): ?>
            <p><?php echo \App\Core\View::component('google_button', ['href' => '/auth/google', 'label' => 'Entrar com o Google']); ?></p>
        <?php else: ?>
            <p class="muted">Login com o Google: em breve (preparado, aguardando credenciais e estudo da implementação).</p>
        <?php endif; ?>
    </section>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
