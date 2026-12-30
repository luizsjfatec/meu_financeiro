<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Repositories\UserRepository;

/** Tela inicial pública e área autenticada (menu + acesso rápido — destinos ainda fake, por ora). */
final class HomeController
{
    public function landing(): void
    {
        if (Auth::isLoggedIn()) {
            Auth::redirect('/home');
        }
        View::render('home/landing', [
            'title' => 'meu_financeiro — controle financeiro pessoal',
            'googleConfigured' => \App\Services\GoogleAuthService::isConfigured(),
        ]);
    }

    public function home(): void
    {
        if (!Auth::isLoggedIn()) {
            if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
                http_response_code(401);
                exit('Sessão expirada. Recarregue a página e entre de novo.');
            }
            Auth::requireAuth();
        }
        // AJAX (botão "← Início" do painel de categorias): só o
        // #area-operacao, para voltar sem recarregar a página.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
            View::partial('home', 'area_operacao');
            return;
        }
        $user = (new UserRepository())->findById((int) Auth::userId());
        View::render('home/index', [
            'title' => 'Início — meu_financeiro',
            'user' => $user,
            'googleConfigured' => \App\Services\GoogleAuthService::isConfigured(),
        ]);
    }
}
