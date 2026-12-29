<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\AuthService;
use App\Services\GoogleAuthService;

final class AuthController
{
    public function showRegister(): void
    {
        if (Auth::isLoggedIn()) {
            Auth::redirect('/home');
        }
        View::render('auth/register', [
            'title' => 'Criar conta — meu_financeiro',
            'errors' => [], 'old' => [], 'success' => false,
            'googleConfigured' => GoogleAuthService::isConfigured(),
        ]);
    }

    public function register(): void
    {
        $result = (new AuthService())->register($_POST);
        if ($result['success']) {
            // Acesso bloqueado até confirmar: NÃO faz login aqui.
            View::render('auth/register_success', [
                'title' => 'Conta criada — meu_financeiro',
                'email' => (string) ($_POST['email'] ?? ''),
            ]);
            return;
        }
        View::render('auth/register', [
            'title' => 'Criar conta — meu_financeiro',
            'errors' => $result['errors'], 'old' => $result['old'], 'success' => false,
            'googleConfigured' => GoogleAuthService::isConfigured(),
        ]);
    }

    public function showLogin(): void
    {
        if (Auth::isLoggedIn()) {
            Auth::redirect('/home');
        }
        View::render('auth/login', [
            'title' => 'Entrar — meu_financeiro',
            'errors' => [], 'old' => [], 'success' => false,
            'googleConfigured' => GoogleAuthService::isConfigured(),
        ]);
    }

    public function login(): void
    {
        $result = (new AuthService())->login($_POST);
        if ($result['success']) {
            Auth::redirect('/home');
        }
        View::render('auth/login', [
            'title' => 'Entrar — meu_financeiro',
            'errors' => $result['errors'], 'old' => $result['old'], 'success' => false,
            'googleConfigured' => GoogleAuthService::isConfigured(),
        ]);
    }

    public function logout(): void
    {
        Auth::logout();
        Auth::redirect('/');
    }

    public function confirmEmail(): void
    {
        $token = (string) ($_GET['token'] ?? '');
        $ok = $token !== '' && (new AuthService())->confirmEmail($token);
        View::render('auth/confirm_email', [
            'title' => 'Confirmação de e-mail — meu_financeiro',
            'success' => $ok,
        ]);
    }

    public function showResendConfirmation(): void
    {
        View::render('auth/resend_confirmation', [
            'title' => 'Reenviar confirmação — meu_financeiro',
            'success' => false, 'errors' => [], 'old' => [],
        ]);
    }

    public function resendConfirmation(): void
    {
        (new AuthService())->resendConfirmation((string) ($_POST['email'] ?? ''));
        View::render('auth/resend_confirmation', [
            'title' => 'Reenviar confirmação — meu_financeiro',
            'success' => true, 'errors' => [], 'old' => [],
        ]);
    }

    public function showForgot(): void
    {
        View::render('auth/forgot_password', [
            'title' => 'Recuperar senha — meu_financeiro',
            'success' => false, 'errors' => [], 'old' => [],
        ]);
    }

    public function forgot(): void
    {
        // Resposta genérica sempre: não revelar se o e-mail existe.
        (new AuthService())->requestPasswordReset((string) ($_POST['email'] ?? ''));
        View::render('auth/forgot_password', [
            'title' => 'Recuperar senha — meu_financeiro',
            'success' => true, 'errors' => [], 'old' => [],
        ]);
    }

    public function showReset(): void
    {
        View::render('auth/reset_password', [
            'title' => 'Redefinir senha — meu_financeiro',
            'token' => (string) ($_GET['token'] ?? ''),
            'errors' => [], 'old' => [], 'success' => false,
        ]);
    }

    public function reset(): void
    {
        $token = (string) ($_POST['token'] ?? '');
        $result = (new AuthService())->resetPassword(
            $token,
            (string) ($_POST['senha'] ?? ''),
            (string) ($_POST['confirmacao'] ?? '')
        );
        if ($result['success']) {
            View::render('auth/reset_password', [
                'title' => 'Redefinir senha — meu_financeiro',
                'token' => '', 'errors' => [], 'old' => [], 'success' => true,
            ]);
            return;
        }
        View::render('auth/reset_password', [
            'title' => 'Redefinir senha — meu_financeiro',
            'token' => $token, 'errors' => $result['errors'], 'old' => $result['old'], 'success' => false,
        ]);
    }

    /** Início do Google OAuth — preparado: sem credenciais, mostra aviso em vez de falhar. */
    public function googleStart(): void
    {
        if (!GoogleAuthService::isConfigured()) {
            http_response_code(503);
            View::render('errors/google_unavailable', [
                'title' => 'Login com Google indisponível',
            ]);
            return;
        }
        // TODO (estudo pendente): gerar state, guardar na sessão e redirecionar
        // para GoogleAuthService::authorizationUrl($state).
        http_response_code(501);
        View::render('errors/google_unavailable', ['title' => 'Login com Google em preparação']);
    }

    /** Callback do Google OAuth — preparado: troca de código/token ainda não implementada. */
    public function googleCallback(): void
    {
        http_response_code(501);
        View::render('errors/google_unavailable', ['title' => 'Login com Google em preparação']);
    }
}
