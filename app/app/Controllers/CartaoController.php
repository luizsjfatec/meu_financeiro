<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\CartaoService;
use App\Services\ContaService;

/**
 * Cadastro de cartões. Mesmo padrão das contas: em AJAX devolve só o
 * fragmento `cartoes/partials/painel` para o #area-operacao da home;
 * em acesso direto, a página completa. POST devolve o painel
 * recarregado (com errors/old em caso de falha). O painel abre sem
 * formulário: só o botão "incluir Cartão" e a lista; o form aparece
 * via GET /cartoes/novo (cadastro) ou /cartoes/editar?id= (alteração),
 * com a primeira conta pré-selecionada.
 */
final class CartaoController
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
        $usuarioId = (int) Auth::userId();
        $dados = array_merge([
            'title' => 'Cartões — meu_financeiro',
            'cartoes' => (new CartaoService())->listar($usuarioId),
            'contas' => (new ContaService())->listar($usuarioId),
            'errors' => [],
            'old' => [],
            'formulario' => null,
            'aviso' => null,
            'viaAjax' => $this->isAjax(),
        ], $extra);

        if ($this->isAjax()) {
            View::partial('cartoes', 'painel', $dados);
            return;
        }
        View::render('cartoes/index', $dados);
    }

    public function index(): void
    {
        $this->responder();
    }

    /** GET /cartoes/novo — painel com o formulário de cadastro visível. */
    public function novo(): void
    {
        $this->responder(['formulario' => ['acao' => 'criar', 'old' => []]]);
    }

    public function store(): void
    {
        $this->exigirAutenticacao();
        $result = (new CartaoService())->criar((int) Auth::userId(), $_POST);
        $this->responder($result['success']
            ? []
            : ['errors' => $result['errors'], 'old' => $result['old'],
               'formulario' => ['acao' => 'criar', 'old' => $result['old']]]);
    }

    /** GET /cartoes/editar?id= — painel em modo de alteração, com os
     *  campos preenchidos com os dados atuais do cartão. */
    public function edit(): void
    {
        $this->exigirAutenticacao();
        $cartao = (new CartaoService())->buscar((int) Auth::userId(), (int) ($_GET['id'] ?? 0));
        if ($cartao === null) {
            $this->responder(['errors' => ['descricao' => 'Cartão não encontrado.']]);
            return;
        }
        $this->responder(['formulario' => ['acao' => 'editar', 'old' => [
            'id' => (int) $cartao['id'],
            'descricao' => $cartao['descricao'],
            'dia_fechamento' => (string) $cartao['dia_fechamento'],
            'dia_pagto' => (string) $cartao['dia_pagto'],
            'conta_id' => (string) $cartao['conta_id'],
        ]]]);
    }

    public function update(): void
    {
        $this->exigirAutenticacao();
        $result = (new CartaoService())->editar((int) Auth::userId(), $_POST);
        $this->responder($result['success']
            ? []
            : ['errors' => $result['errors'], 'old' => $result['old'],
               'formulario' => ['acao' => 'editar', 'old' => $result['old']]]);
    }
}
