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
        Auth::requireAuth();
        $user = (new UserRepository())->findById((int) Auth::userId());
        View::render('home/index', [
            'title' => 'Início — meu_financeiro',
            'user' => $user,
            'googleConfigured' => \App\Services\GoogleAuthService::isConfigured(),
        ]);
    }
}
