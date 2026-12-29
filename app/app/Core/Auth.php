<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Sessão, CSRF e guard de autenticação. Sessão iniciada no Bootstrap. */
final class Auth
{
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** Valida o token CSRF de todo POST; aborta 403 se inválido/ausente. */
    public static function requireCsrf(): void
    {
        $posted = $_POST['_csrf'] ?? '';
        if (!is_string($posted) || !hash_equals(self::csrfToken(), $posted)) {
            http_response_code(403);
            View::render('errors/403', ['title' => 'Token de segurança inválido']);
            throw new RuntimeException('CSRF inválido');
        }
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        // Token novo após o login: o token pré-login não deve ser reutilizável.
        unset($_SESSION['csrf_token']);
        self::csrfToken();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }

    public static function userId(): ?int
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_int($id) ? $id : null;
    }

    public static function isLoggedIn(): bool
    {
        return self::userId() !== null;
    }

    /** Redireciona para /login se não autenticado. */
    public static function requireAuth(): void
    {
        if (!self::isLoggedIn()) {
            self::redirect('/login');
        }
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 303);
        exit;
    }

    /** APP_URL sem barra final; fallback relativo para links absolutos. */
    public static function appUrl(): string
    {
        $url = getenv('APP_URL');
        return $url ? rtrim($url, '/') : '';
    }

    /** URL absoluta de uma rota (para links em e-mail). */
    public static function absoluteUrl(string $path): string
    {
        return self::appUrl() . $path;
    }
}
