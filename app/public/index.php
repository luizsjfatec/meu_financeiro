<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Bootstrap.php';

use App\Controllers\AuthController;
use App\Controllers\CartaoController;
use App\Controllers\CategoriaController;
use App\Controllers\ContaController;
use App\Controllers\HomeController;
use App\Controllers\ImportacaoExtratoController;
use App\Controllers\LancamentoController;
use App\Controllers\ProfileController;
use App\Core\Router;

$router = new Router();

// Tela inicial pública
$router->get('/', [HomeController::class, 'landing']);

// Cadastro / login por e-mail e senha
$router->get('/cadastro', [AuthController::class, 'showRegister']);
$router->post('/cadastro', [AuthController::class, 'register']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/sair', [AuthController::class, 'logout']);

// Confirmação de e-mail e reset de senha (tokens de uso único)
$router->get('/confirmar-email', [AuthController::class, 'confirmEmail']);
$router->get('/confirmacao/reenviar', [AuthController::class, 'showResendConfirmation']);
$router->post('/confirmacao/reenviar', [AuthController::class, 'resendConfirmation']);
$router->get('/recuperar-senha', [AuthController::class, 'showForgot']);
$router->post('/recuperar-senha', [AuthController::class, 'forgot']);
$router->get('/redefinir-senha', [AuthController::class, 'showReset']);
$router->post('/redefinir-senha', [AuthController::class, 'reset']);

// Google OAuth 2.0 — preparado, sem credenciais ainda (ver GoogleAuthService)
$router->get('/auth/google', [AuthController::class, 'googleStart']);
$router->get('/auth/google/callback', [AuthController::class, 'googleCallback']);

// Área autenticada
$router->get('/home', [HomeController::class, 'home']);

// Categorias em 2 níveis (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa)
$router->get('/categorias', [CategoriaController::class, 'index']);
$router->post('/categorias', [CategoriaController::class, 'store']);
$router->post('/categorias/renomear', [CategoriaController::class, 'rename']);
$router->post('/categorias/mover', [CategoriaController::class, 'move']);

// Contas bancárias (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa; edição aceita upload de extrato)
$router->get('/contas', [ContaController::class, 'index']);
$router->post('/contas', [ContaController::class, 'store']);
$router->post('/contas/editar', [ContaController::class, 'update']);
$router->post('/contas/mover', [ContaController::class, 'move']);

// Cartões (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa)
$router->get('/cartoes', [CartaoController::class, 'index']);
$router->get('/cartoes/novo', [CartaoController::class, 'novo']);
$router->post('/cartoes', [CartaoController::class, 'store']);
$router->get('/cartoes/editar', [CartaoController::class, 'edit']);
$router->post('/cartoes/editar', [CartaoController::class, 'update']);

// Lançamentos manuais (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa)
$router->get('/lancamentos', [LancamentoController::class, 'index']);
$router->post('/lancamentos', [LancamentoController::class, 'store']);
$router->post('/lancamentos/editar', [LancamentoController::class, 'update']);

// Importar extrato (fragmento AJAX no #area-operacao da home;
// acesso direto devolve a página completa)
$router->get('/importar-extrato', [ImportacaoExtratoController::class, 'index']);
$router->post('/importar-extrato', [ImportacaoExtratoController::class, 'importar']);

// Meus dados (senha, e-mail de registro, vínculo Google)
$router->get('/meus-dados', [ProfileController::class, 'show']);
$router->post('/meus-dados/senha', [ProfileController::class, 'changePassword']);
$router->post('/meus-dados/email', [ProfileController::class, 'changeEmail']);
$router->post('/meus-dados/desvincular-google', [ProfileController::class, 'unlinkGoogle']);
$router->get('/meus-dados/vincular-google', [ProfileController::class, 'linkGoogleStart']);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
