<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Repositories\AuthProviderRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\GoogleAuthService;

/** "Meus dados": senha, e-mail de registro e vínculo com o Google. */
final class ProfileController
{
    private function renderMeusDados(array $extra = []): void
    {
        $userId = (int) Auth::userId();
        $user = (new UserRepository())->findById($userId);
        $providers = new AuthProviderRepository();
        View::render('profile/index', array_merge([
            'title' => 'Meus dados — meu_financeiro',
            'user' => $user,
            'temSenha' => $providers->findLocalByUserId($userId) !== null,
            'temGoogle' => $providers->findGoogleByUserId($userId) !== null,
            'isGmail' => GoogleAuthService::isGmailEmail((string) ($user['email'] ?? '')),
            'googleConfigured' => GoogleAuthService::isConfigured(),
            'errors' => [], 'notice' => '', 'old' => [],
        ], $extra));
    }

    public function show(): void
    {
        Auth::requireAuth();
        $this->renderMeusDados();
    }

    public function changePassword(): void
    {
        Auth::requireAuth();
        $result = (new AuthService())->setOrChangePassword(
            (int) Auth::userId(),
            (string) ($_POST['senha_atual'] ?? ''),
            (string) ($_POST['nova_senha'] ?? ''),
            (string) ($_POST['confirmacao_senha'] ?? '')
        );
        $this->renderMeusDados($result['success']
            ? ['notice' => 'Senha atualizada.']
            : ['errors' => $result['errors']]);
    }

    public function changeEmail(): void
    {
        Auth::requireAuth();
        $result = (new AuthService())->changeEmail(
            (int) Auth::userId(),
            (string) ($_POST['email_novo'] ?? ''),
            (string) ($_POST['senha_atual'] ?? ''),
            (string) ($_POST['nova_senha'] ?? ''),
            (string) ($_POST['confirmacao_senha'] ?? '')
        );
        if ($result['success']) {
            // Novo e-mail não confirmado: encerra a sessão e exige confirmação.
            Auth::logout();
            View::render('auth/email_changed', [
                'title' => 'E-mail alterado — meu_financeiro',
                'email' => strtolower(trim((string) ($_POST['email_novo'] ?? ''))),
            ]);
            return;
        }
        $this->renderMeusDados(['errors' => $result['errors']]);
    }

    public function unlinkGoogle(): void
    {
        Auth::requireAuth();
        $result = (new AuthService())->unlinkGoogle((int) Auth::userId());
        $this->renderMeusDados($result['success']
            ? ['notice' => 'Conta Google desvinculada.']
            : ['errors' => $result['errors']]);
    }

    /** Início do vínculo manual — preparado: sem credenciais, mostra aviso. */
    public function linkGoogleStart(): void
    {
        Auth::requireAuth();
        $user = (new UserRepository())->findById((int) Auth::userId());
        if ($user === null || !GoogleAuthService::isGmailEmail((string) $user['email'])) {
            $this->renderMeusDados(['errors' => ['google' => 'Vínculo com o Google só é possível para contas @gmail.com.']]);
            return;
        }
        if (!GoogleAuthService::isConfigured()) {
            http_response_code(503);
            View::render('errors/google_unavailable', ['title' => 'Login com Google indisponível']);
            return;
        }
        // TODO (estudo pendente): state na sessão + redirect para
        // GoogleAuthService::authorizationUrl($state); no callback,
        // chamar AuthService::linkGoogleAccount() com o subject verificado.
        http_response_code(501);
        View::render('errors/google_unavailable', ['title' => 'Vínculo com Google em preparação']);
    }
}
