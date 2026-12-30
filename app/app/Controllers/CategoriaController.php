<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\CategoriaService;

/**
 * Cadastro de categorias em 2 níveis.
 *
 * Em AJAX (X-Requested-With) devolve só o fragmento `categorias/partials/painel`
 * para preencher o #area-operacao da home, sem recarregar a página. Em acesso
 * direto devolve a página completa. POSTs sempre devolvem o painel recarregado
 * (com `errors`/`old` em caso de falha), para o JS substituí-lo sem reload.
 */
final class CategoriaController
{
    private function isAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private function exigirAutenticacao(): void
    {
        if (!Auth::isLoggedIn()) {
            if ($this->isAjax()) {
                http_response_code(401);
                exit('Sessão expirada. Recarregue a página e entre de novo.');
            }
            Auth::requireAuth();
        }
    }

    /** @param array<string,mixed> $extra */
    private function responder(array $extra = []): void
    {
        $this->exigirAutenticacao();
        $service = new CategoriaService();
        $dados = array_merge([
            'title' => 'Categorias — meu_financeiro',
            'arvore' => $service->listarArvore((int) Auth::userId()),
            'errors' => [],
            'old' => [],
            'formulario' => null,
            'viaAjax' => $this->isAjax(),
        ], $extra);

        if ($this->isAjax()) {
            View::partial('categorias', 'painel', $dados);
            return;
        }
        View::render('categorias/index', $dados);
    }

    public function index(): void
    {
        $this->responder();
    }

    public function store(): void
    {
        $this->exigirAutenticacao();
        $result = (new CategoriaService())->criar((int) Auth::userId(), $_POST);
        $this->responder($result['success']
            ? []
            : ['errors' => $result['errors'], 'old' => $result['old'], 'formulario' => ['acao' => 'criar', 'old' => $result['old']]]);
    }

    public function rename(): void
    {
        $this->exigirAutenticacao();
        $result = (new CategoriaService())->renomear((int) Auth::userId(), $_POST);
        $this->responder($result['success']
            ? []
            : ['errors' => $result['errors'], 'old' => $result['old'], 'formulario' => ['acao' => 'renomear', 'old' => $result['old']]]);
    }

    public function move(): void
    {
        $this->exigirAutenticacao();
        $result = (new CategoriaService())->mover((int) Auth::userId(), $_POST);
        $this->responder($result['success'] ? [] : ['errors' => $result['errors'], 'old' => $result['old']]);
    }
}
