<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\CartaoService;
use App\Services\CategoriaService;
use App\Services\ContaService;
use App\Services\LancamentoService;

final class LancamentoController
{
    private function isAjax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'; }

    private function responder(array $extra = []): void
    {
        Auth::requireAuth();
        $dados = array_merge([
            'title' => 'Novo Lançamento — meu_financeiro',
            'contas' => (new ContaService())->listar((int)Auth::userId()),
            'cartoes' => (new CartaoService())->listar((int)Auth::userId()),
            'categorias' => (new CategoriaService())->listarArvore((int)Auth::userId()),
            'errors' => [], 'old' => [], 'aviso' => null,
        ], $extra);
        if ($this->isAjax()) View::partial('lancamentos', 'painel', $dados);
        else View::render('lancamentos/index', $dados);
    }

    public function index(): void { $this->responder(); }

    public function store(): void
    {
        Auth::requireAuth();
        $result = (new LancamentoService())->registrar((int)Auth::userId(), $_POST);
        $this->responder($result['success']
            ? ['aviso' => 'Lançamento registrado.', 'old' => $result['old']]
            : ['errors' => $result['errors'], 'old' => $result['old']]);
    }
}
