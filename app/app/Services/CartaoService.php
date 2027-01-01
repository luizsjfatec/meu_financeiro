<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CartaoRepository;
use App\Repositories\ContaRepository;
use PDOException;

/**
 * Cadastro de cartões, por usuário: descrição (<= 20), dia de fechamento
 * e dia de pagto da fatura (dias do mês, 1..31) e a conta bancária
 * que será debitada na fatura. A conta precisa pertencer ao usuário.
 */
final class CartaoService
{
    public const DESCRICAO_MAX = 20;
    public const DIA_MIN = 1;
    public const DIA_MAX = 31;

    private CartaoRepository $cartoes;
    private ContaRepository $contas;

    public function __construct()
    {
        $this->cartoes = new CartaoRepository();
        $this->contas = new ContaRepository();
    }

    /** @return list<array<string,mixed>> */
    public function listar(int $usuarioId): array
    {
        return $this->cartoes->listarPorUsuario($usuarioId);
    }

    /** @return array<string,mixed>|null */
    public function buscar(int $usuarioId, int $id): ?array
    {
        return $id > 0 ? $this->cartoes->findByIdForUser($id, $usuarioId) : null;
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string} */
    public function editar(int $usuarioId, array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $dados = $this->extrairCampos($input);
        $dados['id'] = $id;
        if ($this->cartoes->findByIdForUser($id, $usuarioId) === null) {
            return ['success' => false, 'errors' => ['id' => 'Cartão não encontrado.'], 'old' => $dados, 'aviso' => null];
        }
        $errors = $this->validarCampos($usuarioId, $dados, $id);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => $dados, 'aviso' => null];
        }
        try {
            $this->cartoes->update(
                $id,
                $usuarioId,
                $dados['descricao'],
                (int) $dados['dia_fechamento'],
                (int) $dados['dia_pagto'],
                (int) $dados['conta_id']
            );
        } catch (PDOException $e) {
            error_log('Falha ao editar cartão: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['descricao' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $dados, 'aviso' => null];
        }
        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => null];
    }

    /** @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string} */
    public function criar(int $usuarioId, array $input): array
    {
        $dados = $this->extrairCampos($input);
        $errors = $this->validarCampos($usuarioId, $dados);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => $dados, 'aviso' => null];
        }
        try {
            $this->cartoes->create(
                $usuarioId,
                $dados['descricao'],
                (int) $dados['dia_fechamento'],
                (int) $dados['dia_pagto'],
                (int) $dados['conta_id']
            );
        } catch (PDOException $e) {
            error_log('Falha ao criar cartão: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['descricao' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $dados, 'aviso' => null];
        }
        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => null];
    }

    /** @return array{descricao:string, dia_fechamento:string, dia_pagto:string, conta_id:string} */
    private function extrairCampos(array $input): array
    {
        return [
            'descricao' => trim((string) ($input['descricao'] ?? '')),
            'dia_fechamento' => trim((string) ($input['dia_fechamento'] ?? '')),
            'dia_pagto' => trim((string) ($input['dia_pagto'] ?? '')),
            'conta_id' => trim((string) ($input['conta_id'] ?? '')),
        ];
    }

    /** @param array{descricao:string, dia_fechamento:string, dia_pagto:string, conta_id:string} $dados @return array<string,string> */
    private function validarCampos(int $usuarioId, array $dados, ?int $excluirId = null): array
    {
        $errors = [];
        if ($dados['descricao'] === '') {
            $errors['descricao'] = 'Informe uma descrição para o cartão.';
        } elseif (mb_strlen($dados['descricao']) > self::DESCRICAO_MAX) {
            $errors['descricao'] = 'A descrição precisa ter no máximo ' . self::DESCRICAO_MAX . ' caracteres.';
        } elseif ($this->cartoes->existeDescricao($usuarioId, $dados['descricao'], $excluirId)) {
            $errors['descricao'] = 'Já existe um cartão com esta descrição.';
        }

        foreach (['dia_fechamento' => 'dia de fechamento', 'dia_pagto' => 'dia de pagto'] as $campo => $rotulo) {
            if ($dados[$campo] === '') {
                $errors[$campo] = 'Informe o ' . $rotulo . '.';
            } elseif (!ctype_digit($dados[$campo]) || (int) $dados[$campo] < self::DIA_MIN || (int) $dados[$campo] > self::DIA_MAX) {
                $errors[$campo] = 'O ' . $rotulo . ' precisa ser um dia do mês entre ' . self::DIA_MIN . ' e ' . self::DIA_MAX . '.';
            }
        }

        $contaId = (int) $dados['conta_id'];
        if ($contaId <= 0) {
            $errors['conta_id'] = 'Selecione uma conta.';
        } elseif ($this->contas->findByIdForUser($contaId, $usuarioId) === null) {
            $errors['conta_id'] = 'Conta não encontrada.';
        }
        return $errors;
    }
}
