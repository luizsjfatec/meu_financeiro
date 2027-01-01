<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\CartaoRepository;
use App\Repositories\ContaRepository;
use App\Repositories\LancamentoManualRepository;
use DateTimeImmutable;

final class LancamentoService
{
    private ContaRepository $contas;
    private CartaoRepository $cartoes;
    private LancamentoManualRepository $lancamentos;
    private CategoriaService $categorias;

    public function __construct()
    {
        $this->contas = new ContaRepository();
        $this->cartoes = new CartaoRepository();
        $this->lancamentos = new LancamentoManualRepository();
        $this->categorias = new CategoriaService();
    }

    public function registrar(int $usuarioId, array $input): array
    {
        $old = [
            'tipo' => (string)($input['tipo'] ?? 'conta'), 'data' => trim((string)($input['data'] ?? '')),
            'valor' => trim((string)($input['valor'] ?? '')), 'descricao' => trim((string)($input['descricao'] ?? '')),
            'sem_categoria' => in_array((string)($input['sem_categoria'] ?? ''), ['1', 'on', 'true'], true) ? '1' : '',
            'categoria_id' => trim((string)($input['categoria_id'] ?? '')), 'subcategoria_id' => trim((string)($input['subcategoria_id'] ?? '')), 'natureza' => (string)($input['natureza'] ?? 'despesa'), 'conta_id' => trim((string)($input['conta_id'] ?? '')),
            'cartao_id' => trim((string)($input['cartao_id'] ?? '')), 'parcelas' => trim((string)($input['parcelas'] ?? '1')),
        ];
        $errors = [];
        if (!in_array($old['tipo'], ['conta', 'cartao'], true)) $errors['tipo'] = 'Selecione conta bancária ou cartão.';
        $data = $old['data'];
        $hoje = (new DateTimeImmutable('today'))->format('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data, $m) || !checkdate((int)substr($data, 5, 2), (int)substr($data, 8, 2), (int)substr($data, 0, 4))) {
            $errors['data'] = 'Informe uma data válida.';
        } elseif ($data > $hoje) {
            $errors['data'] = 'A data não pode ser futura.';
        }
        $valor = Moeda::parse($old['valor']);
        if ($valor === null || $valor === 0) $errors['valor'] = 'Informe um valor diferente de zero.';
        if (mb_strlen($old['descricao']) > 30) $errors['descricao'] = 'A descrição precisa ter no máximo 30 caracteres.';
        if ($old['tipo'] === 'conta' && !in_array($old['natureza'], ['despesa', 'receita'], true)) {
            $errors['natureza'] = 'Selecione despesa ou receita.';
        }

        $categoriaId = null;
        $subcategoriaId = null;
        if ($old['sem_categoria'] !== '1') {
            if ($old['categoria_id'] !== '') {
                $categoriaId = filter_var($old['categoria_id'], FILTER_VALIDATE_INT);
                $categoria = $categoriaId !== false && $categoriaId > 0 ? $this->categorias->buscar($usuarioId, $categoriaId) : null;
                if ($categoria === null || $categoria['parent_id'] !== null) {
                    $errors['categoria_id'] = 'Selecione uma categoria principal válida.';
                    $categoriaId = null;
                }
            }
            if ($old['subcategoria_id'] !== '') {
                $subcategoriaId = filter_var($old['subcategoria_id'], FILTER_VALIDATE_INT);
                $subcategoria = $subcategoriaId !== false && $subcategoriaId > 0 ? $this->categorias->buscar($usuarioId, $subcategoriaId) : null;
                if ($subcategoria === null || $categoriaId === null || (int)$subcategoria['parent_id'] !== $categoriaId) {
                    $errors['subcategoria_id'] = 'Selecione uma subcategoria da categoria principal escolhida.';
                    $subcategoriaId = null;
                }
            }
        }

        $conta = null;
        $cartao = null;
        $parcelas = filter_var($old['parcelas'], FILTER_VALIDATE_INT);
        if ($old['tipo'] === 'conta') {
            $conta = $this->contas->findByIdForUser((int)$old['conta_id'], $usuarioId);
            if ($conta === null) $errors['conta_id'] = 'Selecione uma conta válida.';
        } else {
            $cartao = $this->cartoes->findByIdForUser((int)$old['cartao_id'], $usuarioId);
            if ($cartao === null) $errors['cartao_id'] = 'Selecione um cartão válido.';
            if ($parcelas === false || $parcelas < 1 || $parcelas > 120) $errors['parcelas'] = 'Informe entre 1 e 120 parcelas.';
        }
        if ($errors !== []) return ['success' => false, 'errors' => $errors, 'old' => $old];

        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            if ($old['tipo'] === 'conta') {
                $valorConta = abs((int)$valor) * ($old['natureza'] === 'receita' ? 1 : -1);
                $categoriaGravadaId = $old['sem_categoria'] === '1' ? null : ($subcategoriaId ?? $categoriaId);
                $this->lancamentos->inserirConta($usuarioId, (int)$conta['id'], $data, $valorConta,
                    $old['descricao'] === '' ? null : $old['descricao'], $categoriaGravadaId);
            } else {
                // Compra no cartão é sempre uma despesa; o usuário não precisa
                // digitar sinal negativo, e um eventual sinal positivo não a torna receita.
                $valorCartao = -abs((int)$valor);
                $eventoId = $this->lancamentos->criarEventoCartao($usuarioId, (int)$cartao['id'], $data, $valorCartao,
                    (int)$parcelas, $old['descricao'] === '' ? null : $old['descricao'], $old['sem_categoria'] === '1' ? null : ($subcategoriaId ?? $categoriaId));
                $categoriaFaturaId = $this->categorias->garantirCategoria($usuarioId, null, 'Cartões');
                $subcategoriaFaturaId = $this->categorias->garantirCategoria($usuarioId, $categoriaFaturaId, 'Fatura Agrupada');
                $base = intdiv(abs($valorCartao), (int)$parcelas);
                $resto = abs($valorCartao) % (int)$parcelas;
                $sinal = -1;
                $compra = new DateTimeImmutable($data);
                $ano = (int)$compra->format('Y'); $mes = (int)$compra->format('n');
                if ((int)$compra->format('j') > (int)$cartao['dia_fechamento']) { $mes++; if ($mes > 12) {$mes=1;$ano++;} }
                for ($i = 0; $i < (int)$parcelas; $i++) {
                    $mesParcela = $mes + $i; $anoParcela = $ano + intdiv($mesParcela - 1, 12); $mesParcela = (($mesParcela - 1) % 12) + 1;
                    $ultimoDia = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $anoParcela, $mesParcela)))->format('t');
                    $dia = min((int)$cartao['dia_pagto'], $ultimoDia);
                    $vencimento = sprintf('%04d-%02d-%02d', $anoParcela, $mesParcela, $dia);
                    $valorParcela = $sinal * ($base + ($i < $resto ? 1 : 0));
                    $descricaoParcela = $old['descricao'] !== '' ? $old['descricao'] . ' (' . ($i + 1) . '/' . $parcelas . ')' : 'Fatura ' . $cartao['descricao'] . ' (' . ($i + 1) . '/' . $parcelas . ')';
                    $this->lancamentos->criarParcela($eventoId, $i + 1, $vencimento, $valorParcela, $usuarioId,
                        (int)$cartao['conta_id'], $descricaoParcela, $subcategoriaFaturaId);
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Falha ao registrar lançamento: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['geral' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $old];
        }
        return ['success' => true, 'errors' => [], 'old' => ['data' => $data]];
    }
}
