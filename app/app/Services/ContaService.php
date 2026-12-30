<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ContaRepository;
use DateTimeImmutable;
use PDOException;

/**
 * Cadastro de contas bancárias, por usuário. Criação usa apelido,
 * descrição e tipo; a `ordem` é atribuída automaticamente (última + 1)
 * e não vem do formulário. Edição permite os mesmos campos mais a
 * base de saldo (data de início + saldo anterior) — ou upload de
 * extrato, que captura a base do arquivo (ver ImportacaoExtratoService)
 * — sem alterar a ordem, que só muda ao mover na lista.
 */
final class ContaService
{
    public const APELIDO_MAX = 20;
    public const DESCRICAO_MAX = 100;
    public const ORDEM_MAX = 9999;
    public const TIPOS = ['ContaCorrente', 'Investimento'];

    private ContaRepository $contas;

    public function __construct()
    {
        $this->contas = new ContaRepository();
    }

    /** @return list<array<string,mixed>> */
    public function listar(int $usuarioId): array
    {
        return $this->contas->listarPorUsuario($usuarioId);
    }

    /** @return array<string,mixed>|null */
    public function buscar(int $usuarioId, int $id): ?array
    {
        return $this->contas->findByIdForUser($id, $usuarioId);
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
            $ordem = $this->contas->proximaOrdem($usuarioId);
            if ($ordem > self::ORDEM_MAX) {
                return ['success' => false, 'errors' => ['apelido' => 'Limite de ' . self::ORDEM_MAX . ' contas atingido.'], 'old' => $dados, 'aviso' => null];
            }
            $this->contas->create(
                $usuarioId,
                $dados['apelido'],
                $dados['descricao'],
                $dados['tipo'],
                $ordem
            );
        } catch (PDOException $e) {
            error_log('Falha ao criar conta: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['apelido' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $dados, 'aviso' => null];
        }
        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => null];
    }

    /**
     * Edita os campos. Com upload de extrato, os campos de data de
     * início/saldo anterior do formulário são ignorados: a base é
     * captada do extrato (ver ImportacaoExtratoService).
     *
     * @param array<string,mixed> $arquivo entrada de $_FILES (vazia = sem upload)
     * @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string}
     */
    public function editar(int $usuarioId, array $input, array $arquivo = []): array
    {
        $id = (int) ($input['id'] ?? 0);
        $dados = $this->extrairCampos($input);
        $dados['id'] = $id;
        $dados['data_inicio'] = trim((string) ($input['data_inicio'] ?? ''));
        $dados['saldo_anterior'] = trim((string) ($input['saldo_anterior'] ?? ''));
        $conta = $id > 0 ? $this->contas->findByIdForUser($id, $usuarioId) : null;
        if ($conta === null) {
            return ['success' => false, 'errors' => ['id' => 'Conta não encontrada.'], 'old' => $dados, 'aviso' => null];
        }
        $errors = $this->validarCampos($usuarioId, $dados, $id);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'old' => $dados, 'aviso' => null];
        }

        $temUpload = isset($arquivo['error']) && (int) $arquivo['error'] !== UPLOAD_ERR_NO_FILE;
        if ($temUpload) {
            // Salva os campos do cadastro e delega a base ao extrato.
            try {
                $this->contas->update($id, $usuarioId, $dados['apelido'], $dados['descricao'], $dados['tipo']);
            } catch (PDOException $e) {
                error_log('Falha ao editar conta: ' . $e->getMessage());
                return ['success' => false, 'errors' => ['apelido' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $dados, 'aviso' => null];
            }
            $resultado = (new ImportacaoExtratoService())->importar($usuarioId, $id, $arquivo);
            if (!$resultado['success']) {
                $resultado['old'] = $dados;
            }
            return $resultado;
        }

        $base = $this->extrairBase($input);
        if ($base['errors'] !== []) {
            return ['success' => false, 'errors' => $base['errors'], 'old' => $dados, 'aviso' => null];
        }
        try {
            $this->contas->update($id, $usuarioId, $dados['apelido'], $dados['descricao'], $dados['tipo']);
            $this->contas->updateBase($id, $usuarioId, $base['data_inicio'], $base['saldo_anterior_centavos']);
        } catch (PDOException $e) {
            error_log('Falha ao editar conta: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['apelido' => 'Não foi possível salvar agora. Tente de novo.'], 'old' => $dados, 'aviso' => null];
        }
        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => null];
    }

    /** @return array{apelido:string, descricao:?string, tipo:string} */
    private function extrairCampos(array $input): array
    {
        $apelido = trim((string) ($input['apelido'] ?? ''));
        $descricao = trim((string) ($input['descricao'] ?? ''));
        return [
            'apelido' => $apelido,
            'descricao' => $descricao === '' ? null : $descricao,
            'tipo' => (string) ($input['tipo'] ?? ''),
        ];
    }

    /**
     * Move uma conta para cima ou para baixo na lista, trocando `ordem`
     * com o vizinho. `id` nunca muda.
     *
     * @return array{success:bool, errors:array<string,string>, old:array<string,mixed>, aviso:?string}
     */
    public function mover(int $usuarioId, array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $direcao = (string) ($input['direcao'] ?? '');
        $old = ['id' => $id, 'direcao' => $direcao];

        if ($id <= 0 || !in_array($direcao, ['cima', 'baixo'], true)) {
            return ['success' => false, 'errors' => ['id' => 'Movimento inválido.'], 'old' => $old, 'aviso' => null];
        }
        $conta = $this->contas->findByIdForUser($id, $usuarioId);
        if ($conta === null) {
            return ['success' => false, 'errors' => ['id' => 'Conta não encontrada.'], 'old' => $old, 'aviso' => null];
        }

        $contas = $this->contas->listarPorUsuario($usuarioId);
        $posicao = null;
        foreach ($contas as $i => $item) {
            if ((int) $item['id'] === $id) {
                $posicao = $i;
                break;
            }
        }
        if ($posicao === null) {
            return ['success' => false, 'errors' => ['id' => 'Conta não encontrada.'], 'old' => $old, 'aviso' => null];
        }

        $vizinho = $direcao === 'cima' ? ($contas[$posicao - 1] ?? null) : ($contas[$posicao + 1] ?? null);
        if ($vizinho === null) {
            return ['success' => false, 'errors' => ['id' => $direcao === 'cima' ? 'Já está no início da lista.' : 'Já está no fim da lista.'], 'old' => $old, 'aviso' => null];
        }

        try {
            $this->contas->trocarOrdem(
                $id,
                (int) $conta['ordem'],
                (int) $vizinho['id'],
                (int) $vizinho['ordem'],
                $usuarioId
            );
        } catch (PDOException $e) {
            error_log('Falha ao mover conta: ' . $e->getMessage());
            return ['success' => false, 'errors' => ['id' => 'Não foi possível mover agora. Tente de novo.'], 'old' => $old, 'aviso' => null];
        }

        return ['success' => true, 'errors' => [], 'old' => [], 'aviso' => null];
    }

    /** @return array{errors:array<string,string>, data_inicio:?string, saldo_anterior_centavos:?int} */
    private function extrairBase(array $input): array
    {
        $data = trim((string) ($input['data_inicio'] ?? ''));
        $saldoBruto = trim((string) ($input['saldo_anterior'] ?? ''));
        if ($data === '' && $saldoBruto === '') {
            return ['errors' => [], 'data_inicio' => null, 'saldo_anterior_centavos' => null];
        }
        $errors = [];
        $dataValida = null;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $errors['data_inicio'] = 'Informe a data de início (aaaa-mm-dd) junto com o saldo anterior.';
        } else {
            $dataValida = (new DateTimeImmutable($data))->format('Y-m-d');
        }
        $saldo = Moeda::parse($saldoBruto);
        if ($saldo === null) {
            $errors['saldo_anterior'] = 'Informe o saldo anterior à data de início (ex.: 1.234,56) junto com a data.';
        }
        return ['errors' => $errors, 'data_inicio' => $dataValida, 'saldo_anterior_centavos' => $saldo];
    }

    /** @param array{apelido:string, descricao:?string, tipo:string} $dados @return array<string,string> */
    private function validarCampos(int $usuarioId, array $dados, ?int $excluirId = null): array
    {
        $errors = [];
        if ($dados['apelido'] === '') {
            $errors['apelido'] = 'Informe um apelido curto para a conta.';
        } elseif (mb_strlen($dados['apelido']) > self::APELIDO_MAX) {
            $errors['apelido'] = 'O apelido precisa ter no máximo ' . self::APELIDO_MAX . ' caracteres.';
        } elseif ($this->contas->existeApelido($usuarioId, $dados['apelido'], $excluirId)) {
            $errors['apelido'] = 'Já existe uma conta com este apelido.';
        }
        if ($dados['descricao'] !== null && mb_strlen($dados['descricao']) > self::DESCRICAO_MAX) {
            $errors['descricao'] = 'A descrição precisa ter no máximo ' . self::DESCRICAO_MAX . ' caracteres.';
        }
        if (!in_array($dados['tipo'], self::TIPOS, true)) {
            $errors['tipo'] = 'O tipo precisa ser ContaCorrente ou Investimento.';
        }
        return $errors;
    }
}
