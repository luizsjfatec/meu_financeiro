<?php
$menuMobile = [
    ['label' => 'Home', 'href' => '/home'],
    'sep',
    ['label' => 'Novo Lançamento', 'area' => '/lancamentos'],
    ['label' => 'Importar Extrato', 'area' => '/importar-extrato'],
    ['label' => 'Lançamentos/Histórico', 'area' => '/lancamentos'],
    'sep',
    ['label' => 'Saldos', 'fake' => true],
    ['label' => 'Fluxo Caixa', 'fake' => true],
    ['label' => 'Cartões/Faturas', 'fake' => true],
    'sep',
    ['label' => 'Contas Bancárias', 'area' => '/contas'],
    ['label' => 'Cartões', 'area' => '/cartoes'],
    ['label' => 'Categorias', 'area' => '/categorias'],
    ['label' => 'Recorrentes', 'fake' => true],
    'sep',
    ['label' => 'Meus Dados', 'href' => '/meus-dados'],
];

$menuDesktop = [
    ['label' => 'Home', 'href' => '/home'],
    ['label' => 'Lançamentos', 'children' => [
        ['label' => 'Novo', 'area' => '/lancamentos'],
        ['label' => 'Importar Extrato', 'area' => '/importar-extrato'],
        ['label' => 'Histórico', 'area' => '/lancamentos'],
        ['label' => 'Recorrentes', 'fake' => true],
    ]],
    ['label' => 'Cadastro', 'children' => [
        ['label' => 'Contas', 'area' => '/contas'],
        ['label' => 'Cartões', 'area' => '/cartoes'],
        ['label' => 'Categorias', 'area' => '/categorias'],
    ]],
    ['label' => 'Relatórios', 'children' => [
        ['label' => 'Saldos', 'fake' => true],
        ['label' => 'Fluxo de Caixa', 'fake' => true],
        ['label' => 'Faturas de Cartões', 'fake' => true],
    ], 'alignRight' => true],
    ['label' => 'Meus Dados', 'href' => '/meus-dados'],
];

?>
<?php \App\Core\View::partial('layout', 'head', ['title' => $title]); ?>
<main class="container container--home">
    <header class="topbar">
        <div class="topbar-start">
            <button type="button" class="hamburger" data-action="toggle-mobile-menu"
                    aria-expanded="false" aria-controls="mobile-menu" aria-label="Abrir menu">
                <span aria-hidden="true"></span>
                <span aria-hidden="true"></span>
                <span aria-hidden="true"></span>
            </button>
            <img class="logo-small" src="/img/logo_small.png" alt="" aria-hidden="true" width="32" height="32">
            <h1 class="greeting-title">Olá, <?php echo e($user['nome'] ?? ''); ?></h1>
        </div>

        <nav class="desktop-nav" aria-label="Menu principal">
            <ul class="desktop-nav-list">
                <?php foreach ($menuDesktop as $item): ?>
                    <?php if (!empty($item['children'])): ?>
                        <li class="desktop-nav-item<?php echo !empty($item['alignRight']) ? ' desktop-nav-item--align-right' : ''; ?>">
                            <button type="button" class="desktop-nav-toggle" data-action="toggle-desktop-submenu"
                                    aria-haspopup="true" aria-expanded="false">
                                <?php echo e($item['label']); ?> <span class="chevron" aria-hidden="true">▾</span>
                            </button>
                            <ul class="desktop-submenu">
                                <?php foreach ($item['children'] as $child): ?>
                                    <li>
                                        <?php if (!empty($child['area'])): ?>
                                            <button type="button" class="desktop-submenu-item" data-action="abrir-area"
                                                    data-url="<?php echo e($child['area']); ?>">
                                                <?php echo e($child['label']); ?>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="desktop-submenu-item" data-action="em-breve"
                                                    data-label="<?php echo e($child['label']); ?>">
                                                <?php echo e($child['label']); ?>
                                            </button>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="desktop-nav-item">
                            <a class="desktop-nav-link" href="<?php echo e($item['href']); ?>"><?php echo e($item['label']); ?></a>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
                <li class="desktop-nav-item">
                    <form method="post" action="/sair" class="desktop-nav-logout-form">
                        <?php echo \App\Core\View::component('form/csrf'); ?>
                        <button type="submit" class="desktop-nav-link">Sair</button>
                    </form>
                </li>
            </ul>
        </nav>
    </header>

    <div class="mobile-menu-backdrop" data-action="close-mobile-menu" aria-hidden="true"></div>
    <nav id="mobile-menu" class="mobile-menu" aria-label="Menu principal">
        <div class="mobile-menu-header">
            <img class="logo-small" src="/img/logo_small.png" alt="" aria-hidden="true" width="32" height="32">
            <span class="mobile-menu-title">Menu</span>
            <button type="button" class="mobile-menu-close" data-action="close-mobile-menu" aria-label="Fechar menu">×</button>
        </div>
        <ul class="mobile-menu-list">
            <?php foreach ($menuMobile as $item): ?>
                <?php if ($item === 'sep'): ?>
                    <li class="mobile-menu-separator" aria-hidden="true"></li>
                <?php elseif (!empty($item['area'])): ?>
                    <li>
                        <button type="button" class="mobile-menu-item" data-action="abrir-area"
                                data-url="<?php echo e($item['area']); ?>">
                            <?php echo e($item['label']); ?>
                        </button>
                    </li>
                <?php elseif (!empty($item['fake'])): ?>
                    <li>
                        <button type="button" class="mobile-menu-item" data-action="em-breve"
                                data-label="<?php echo e($item['label']); ?>">
                            <?php echo e($item['label']); ?>
                        </button>
                    </li>
                <?php else: ?>
                    <li>
                        <a class="mobile-menu-item" href="<?php echo e($item['href']); ?>"><?php echo e($item['label']); ?></a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="/sair" class="mobile-menu-logout-form">
            <?php echo \App\Core\View::component('form/csrf'); ?>
            <button type="submit" class="mobile-menu-item">Sair</button>
        </form>
    </nav>

    <div id="area-operacao" data-area-operacao>
        <?php \App\Core\View::partial('home', 'area_operacao'); ?>
    </div>
</main>
<script src="<?php echo e(\App\Core\View::assetUrl('js/App.js')); ?>" defer></script>
</body>
</html>
