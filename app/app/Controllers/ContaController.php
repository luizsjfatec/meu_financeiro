<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Repositories\ImportacaoExtratoRepository;
use App\Services\ContaService;

/**
 * Cadastro de contas bancárias. Mesmo padrão das categorias: em AJAX
 * devolve só o fragmento `contas/partials/painel` para o
 * #area-operacao da home; em acesso direto, a página completa.
 * POSTs devolvem o painel recarregado (com errors/old em caso de falha).
 */
final class ContaController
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
        $service = new ContaService();
        $dados = array_merge([
            'title' => 'Contas — meu_financeiro',
            'contas' => $service->listar($usuarioId),
            'errors' => [],
            'old' => [],
            'formulario' => null,
            'importacoes' => [],
            'aviso' => null,
            'viaAjax' => $this->isAjax(),
        ], $extra);

        // Histórico de importações só quando um formulário de edição
        // está aberto (o painel mostra as importações daquela conta).
        $formulario = $dados['formulario'] ?? null;
        if (is_array($formulario) && ($formulario['acao'] ?? '') === 'editar' && !empty($formulario['old']['id'])) {
            $dados['importacoes'] = (new ImportacaoExtratoRepository())
                ->listarRecentesPorConta((int) $formulario['old']['id']);
        }

        if ($this->isAjax()) {
            View::partial('contas', 'painel', $dados);
            return;
        }
        View::render('contas/index', $dados);
    }

    public function index(): void
    {
        $this->responder();
    }

    public function store(): void
    {
        $this->exigirAutenticacao();
        $result = (new ContaService())->criar((int) Auth::userId(), $_POST);
        $this->responder($result['success']
            ? []
            : ['errors' => $result['errors'], 'old' => $result['old'], 'formulario' => ['acao' => 'criar', 'old' => $result['old']]]);
    }

    public function move(): void
    {
        $this->exigirAutenticacao();
        $result = (new ContaService())->mover((int) Auth::userId(), $_POST);
        $this->responder($result['success'] ? [] : ['errors' => $result['errors'], 'old' => $result['old']]);
    }

    public function update(): void
    {
        $this->exigirAutenticacao();
        $arquivo = isset($_FILES['arquivo']) && is_array($_FILES['arquivo']) ? $_FILES['arquivo'] : [];
        $result = (new ContaService())->editar((int) Auth::userId(), $_POST, $arquivo);
        $this->responder($result['success']
            ? ['aviso' => $result['aviso']]
            : ['errors' => $result['errors'], 'old' => $result['old'], 'formulario' => ['acao' => 'editar', 'old' => $result['old']]]);
    }
}
