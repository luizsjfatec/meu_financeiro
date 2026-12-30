<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOException;

/**
 * Contas bancárias por usuário. `id` é a PK (ligada aos lançamentos);
 * `ordem` é só apresentação: atribuída automaticamente (última + 1) na
 * criação e só muda ao trocar com o vizinho. Saldo atual é
 * calculado na leitura: saldo anterior (se houver) + soma de todos os
 * lançamentos da conta.
 *
 * @phpstan-type ContaRow array{id:int, usuario_id:int, apelido:string, descricao:?string, tipo:string, ordem:int, data_inicio:?string, saldo_anterior_centavos:?int, saldo_atual_centavos:int, criado_em:string, atualizado_em:string}
 */
final class ContaRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** @return list<ContaRow> */
    public function listarPorUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.usuario_id, c.apelido, c.descricao, c.tipo, c.ordem,
                    c.data_inicio, c.saldo_anterior_centavos, c.criado_em, c.atualizado_em,
                    COALESCE(c.saldo_anterior_centavos, 0)
                        + COALESCE((SELECT SUM(l.valor_centavos) FROM lancamentos l
                                    WHERE l.conta_id = c.id), 0) AS saldo_atual_centavos
             FROM contas c
             WHERE c.usuario_id = :usuario_id
             ORDER BY c.ordem'
        );
        $stmt->execute(['usuario_id' => $usuarioId]);
        return $stmt->fetchAll();
    }

    /** @return ContaRow|null */
    public function findByIdForUser(int $id, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.usuario_id, c.apelido, c.descricao, c.tipo, c.ordem,
                    c.data_inicio, c.saldo_anterior_centavos, c.criado_em, c.atualizado_em,
                    COALESCE(c.saldo_anterior_centavos, 0)
                        + COALESCE((SELECT SUM(l.valor_centavos) FROM lancamentos l
                                    WHERE l.conta_id = c.id), 0) AS saldo_atual_centavos
             FROM contas c
             WHERE c.id = :id AND c.usuario_id = :usuario_id'
        );
        $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existeApelido(int $usuarioId, string $apelido, ?int $excluirId = null): bool
    {
        $sql = 'SELECT 1 FROM contas
                WHERE usuario_id = :usuario_id AND lower(apelido) = lower(:apelido)';
        $params = ['usuario_id' => $usuarioId, 'apelido' => $apelido];
        if ($excluirId !== null) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetch() !== false;
    }

    /** Próxima ordem livre: última ordem do usuário + 1 (1 se não houver contas). */
    public function proximaOrdem(int $usuarioId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(ordem), 0) + 1 FROM contas WHERE usuario_id = :usuario_id'
        );
        $stmt->execute(['usuario_id' => $usuarioId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Troca `ordem` de duas contas do mesmo usuário, numa transação.
     * Um único UPDATE com CASE não serve: o Postgres verifica o índice
     * único linha a linha. A sentinela é MAX(ordem)+1 do usuário
     * (livre e dentro do CHECK 1..9999 — diferente das categorias, que
     * usam 0, contas não admitem valor fora da faixa).
     */
    public function trocarOrdem(int $idA, int $ordemA, int $idB, int $ordemB, int $usuarioId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT COALESCE(MAX(ordem), 0) + 1 FROM contas WHERE usuario_id = :usuario_id'
            );
            $stmt->execute(['usuario_id' => $usuarioId]);
            $sentinela = (int) $stmt->fetchColumn();

            $this->pdo->prepare('UPDATE contas SET ordem = :ordem, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['ordem' => $sentinela, 'id' => $idA, 'usuario_id' => $usuarioId]);
            $this->pdo->prepare('UPDATE contas SET ordem = :ordem, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['ordem' => $ordemA, 'id' => $idB, 'usuario_id' => $usuarioId]);
            $this->pdo->prepare('UPDATE contas SET ordem = :ordem, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['ordem' => $ordemB, 'id' => $idA, 'usuario_id' => $usuarioId]);
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function create(
        int $usuarioId,
        string $apelido,
        ?string $descricao,
        string $tipo,
        int $ordem
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO contas (usuario_id, apelido, descricao, tipo, ordem)
             VALUES (:usuario_id, :apelido, :descricao, :tipo, :ordem) RETURNING id'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':apelido', $apelido, PDO::PARAM_STR);
        $stmt->bindValue(':descricao', $descricao, $descricao === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':tipo', $tipo, PDO::PARAM_STR);
        $stmt->bindValue(':ordem', $ordem, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /** Edita os campos do cadastro (sem tocar em ordem, data_inicio/saldo anterior). */
    public function update(
        int $id,
        int $usuarioId,
        string $apelido,
        ?string $descricao,
        string $tipo
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE contas
             SET apelido = :apelido, descricao = :descricao, tipo = :tipo,
                 atualizado_em = now()
             WHERE id = :id AND usuario_id = :usuario_id'
        );
        $stmt->bindValue(':apelido', $apelido, PDO::PARAM_STR);
        $stmt->bindValue(':descricao', $descricao, $descricao === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':tipo', $tipo, PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /** Define (ou limpa, com ambos null) a base de saldo anterior à data de início. */
    public function updateBase(
        int $id,
        int $usuarioId,
        ?string $dataInicio,
        ?int $saldoAnteriorCentavos
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE contas
             SET data_inicio = :data_inicio, saldo_anterior_centavos = :saldo_anterior,
                 atualizado_em = now()
             WHERE id = :id AND usuario_id = :usuario_id'
        );
        $stmt->bindValue(':data_inicio', $dataInicio, $dataInicio === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':saldo_anterior', $saldoAnteriorCentavos, $saldoAnteriorCentavos === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->execute();
    }
}
