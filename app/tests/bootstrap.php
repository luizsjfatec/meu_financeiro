<?php

declare(strict_types=1);

// Bootstrap dos testes (PHPUnit). Roda DENTRO do container web, contra um
// banco de teste descartável — nunca contra o banco de desenvolvimento.
// Ver app/tests/README.md.

$dbName = getenv('DB_NAME') ?: '';
if ($dbName === '' || stripos($dbName, 'test') === false) {
    fwrite(STDERR, "Testes abortados: DB_NAME ({$dbName}) não é um banco de teste.\n"
        . "Use, ex.: docker exec -e DB_NAME=meu_financeiro_test meu_financeiro-web-1 php vendor/bin/phpunit\n");
    exit(1);
}
foreach (['DB_HOST', 'DB_USER', 'DB_PASSWORD'] as $var) {
    if (getenv($var) === false || getenv($var) === '') {
        fwrite(STDERR, "Testes abortados: variável {$var} não configurada.\n");
        exit(1);
    }
}

// Nenhum e-mail real nem OAuth real durante os testes: placeholders fazem
// Mailer::isConfigured()/GoogleAuthService::isConfigured() retornarem false.
putenv('RESEND_API_KEY=troque-esta-api-key-local');
putenv('RESEND_FROM=troque-este-endereco-no-dominio-verificado');
putenv('GOOGLE_OAUTH_CLIENT_ID=troque-este-client-id-local');
putenv('GOOGLE_OAUTH_CLIENT_SECRET=troque-este-client-secret-local');

require_once __DIR__ . '/../app/autoload.php';
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

// Auth::login()/consumeState() usam $_SESSION — no CLI a sessão é local
// ao processo do PHPUnit, sem cookie nem arquivo compartilhado com o web.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

\App\Core\View::setViewsDir(__DIR__ . '/../app/Views');
\App\Core\View::setPublicDir(__DIR__ . '/../public');

// O helper e() vive no Bootstrap.php (carregado só pelo front controller);
// as views de erro usam e(), então definimos aqui o mesmo escape.
if (!function_exists('e')) {
    function e(string|int|null $value): string
    {
        return \App\Core\View::escape($value);
    }
}
