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

    /** Início do login com o Google: state na sessão + redirect para a autorização. */
    public function googleStart(): void
    {
        if (Auth::isLoggedIn()) {
            Auth::redirect('/home');
        }
        if (!GoogleAuthService::isConfigured()) {
            http_response_code(503);
            View::render('errors/google_unavailable', [
                'title' => 'Login com Google indisponível',
            ]);
            return;
        }
        Auth::redirect(GoogleAuthService::startFlow('login'));
    }

    /**
     * Callback do Google: valida state, troca o code por id_token,
     * verifica a assinatura e despacha por intenção: login
     * (AuthService::handleGoogleIdentity — cria ou funde a conta) ou
     * vínculo manual ("Meus dados", linkGoogleAccount).
     */
    public function googleCallback(): void
    {
        $state = (string) ($_GET['state'] ?? '');
        $code = (string) ($_GET['code'] ?? '');
        $intent = $state !== '' ? GoogleAuthService::consumeState($state) : null;
        if ($intent === null || $code === '' || !GoogleAuthService::isConfigured()) {
            error_log('Callback Google recusado: ' . ($state === '' ? 'sem state' : ($intent === null ? 'state inválido/expirado' : ($code === '' ? 'sem code' : 'não configurado'))));
            http_response_code(400);
            View::render('errors/google_failed', [
                'title' => 'Login com Google falhou',
                'message' => 'A solicitação expirou ou foi cancelada. Tente novamente.',
            ]);
            return;
        }
        $idToken = GoogleAuthService::exchangeCode($code);
        $profile = $idToken !== null ? GoogleAuthService::verifyIdToken($idToken) : null;
        if ($profile === null) {
            http_response_code(400);
            View::render('errors/google_failed', [
                'title' => 'Login com Google falhou',
                'message' => 'Não foi possível validar a resposta do Google. Tente novamente.',
            ]);
            return;
        }
        if ($intent === 'vincular') {
            if (!Auth::isLoggedIn()) {
                Auth::redirect('/login');
            }
            $result = (new AuthService())->linkGoogleAccount(
                (int) Auth::userId(), $profile['sub'], $profile['email']
            );
            if ($result['success']) {
                Auth::redirect('/meus-dados');
            }
            http_response_code(400);
            View::render('errors/google_failed', [
                'title' => 'Vínculo com o Google falhou',
                'message' => $result['errors']['google'] ?? 'Não foi possível vincular esta conta do Google.',
            ]);
            return;
        }
        $result = (new AuthService())->handleGoogleIdentity($profile);
        if ($result['success']) {
            Auth::redirect('/home');
        }
        http_response_code(400);
        View::render('errors/google_failed', [
            'title' => 'Login com Google falhou',
            'message' => $result['errors']['google'] ?? 'Não foi possível entrar com o Google.',
        ]);
    }
}
