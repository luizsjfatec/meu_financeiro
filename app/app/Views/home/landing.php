<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container">
    <header class="hero">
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
            <p><a class="btn btn-google" href="/auth/google">Entrar com o Google</a></p>
        <?php else: ?>
            <p class="muted">Login com o Google: em breve (preparado, aguardando credenciais e estudo da implementação).</p>
        <?php endif; ?>
    </section>
</main>
<script src="/js/App.js" defer></script>
</body>
</html>
