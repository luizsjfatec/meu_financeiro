<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Services\ContaService;
use App\Services\ImportacaoExtratoService;

/**
 * Tela específica de importar extrato. Mesmo padrão de ContaController:
 * em AJAX devolve só o fragmento `extratos/partials/painel` para o
 * #area-operacao da home; em acesso direto, a página completa.
 * A tela mostra apenas a listbox de contas (id + apelido) e o upload;
 * a importação em si é delegada a ImportacaoExtratoService, sem regra
 * duplicada. POST devolve o painel recarregado (com errors/old em caso
 * de falha).
 */
final class ImportacaoExtratoController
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
        $dados = array_merge([
            'title' => 'Importar Extrato — meu_financeiro',
            'contas' => (new ContaService())->listar((int) Auth::userId()),
            'errors' => [],
            'old' => [],
            'aviso' => null,
            'viaAjax' => $this->isAjax(),
        ], $extra);

        // Status de importação (último registro + períodos faltantes)
        // de cada conta, exibido para a conta selecionada no painel.
        if ($dados['contas'] !== []) {
            $servico = new ImportacaoExtratoService();
            $dados['statusPorConta'] = [];
            foreach ($dados['contas'] as $conta) {
                $dados['statusPorConta'][(int) $conta['id']] = $servico->statusDaConta((int) Auth::userId(), (int) $conta['id']);
            }
        }

        if ($this->isAjax()) {
            View::partial('extratos', 'painel', $dados);
            return;
        }
        View::render('extratos/index', $dados);
    }

    public function index(): void
    {
        $this->responder();
    }

    public function importar(): void
    {
        $this->exigirAutenticacao();
        $usuarioId = (int) Auth::userId();
        $contas = (new ContaService())->listar($usuarioId);

        // Sem contas cadastradas: o painel mostra o estado vazio
        // com botão para a tela de cadastro de contas.
        if ($contas === []) {
            $this->responder();
            return;
        }

        $contaId = (int) ($_POST['conta_id'] ?? 0);
        $pertenceAoUsuario = false;
        foreach ($contas as $conta) {
            if ((int) $conta['id'] === $contaId) {
                $pertenceAoUsuario = true;
                break;
            }
        }
        if ($contaId <= 0) {
            $this->responder([
                'errors' => ['conta_id' => 'Selecione uma conta.'],
                'old' => ['conta_id' => $contaId],
            ]);
            return;
        }
        if (!$pertenceAoUsuario) {
            $this->responder([
                'errors' => ['conta_id' => 'Conta não encontrada.'],
                'old' => ['conta_id' => $contaId],
            ]);
            return;
        }

        $arquivo = isset($_FILES['arquivo']) && is_array($_FILES['arquivo']) ? $_FILES['arquivo'] : [];
        $result = (new ImportacaoExtratoService())->importar($usuarioId, $contaId, $arquivo);
        if ($result['success']) {
            // Preserva a conta selecionada: o usuário pode importar vários
            // extratos seguidos sem re-selecionar a conta a cada vez.
            $this->responder([
                'aviso' => $result['aviso'],
                'old' => ['conta_id' => $contaId],
            ]);
            return;
        }
        // O service devolve old['id']; a tela usa old['conta_id'].
        $this->responder([
            'errors' => $result['errors'],
            'old' => ['conta_id' => $contaId],
        ]);
    }
}
