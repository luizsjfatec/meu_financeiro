<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\View;

require_once __DIR__ . '/autoload.php';

$appEnv = getenv('APP_ENV') ?: 'dev';
$isProd = $appEnv === 'prod';

if ($isProd) {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

// Em produção sem HTTPS, barrar (sessão/CSRF exigem transporte seguro).
if ($isProd && !$isHttps) {
    http_response_code(503);
    exit('Produção exige HTTPS.');
}

// Sessão antes de qualquer saída. Cookie só até fechar o navegador,
// httponly, secure somente em HTTPS. SameSite=Lax (não Strict): o
// callback do Google volta de outro site via redirecionamento GET de
// nível superior e precisa do cookie da sessão para validar o state;
// POSTs seguem protegidos pelo token CSRF.
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// CSRF gerado já no Bootstrap (disponível para qualquer view).
Auth::csrfToken();

View::setViewsDir(__DIR__ . '/Views');
View::setPublicDir(__DIR__ . '/../public');

/** Escape de saída para views (HTML). */
function e(string|int|null $value): string
{
    return View::escape($value);
}
