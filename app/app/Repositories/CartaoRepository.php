<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Cartões de crédito por usuário. A listagem traz o apelido da conta
 * bancária de débito (join com contas) para exibição sem consulta extra.
 *
 * @phpstan-type CartaoRow array{id:int, usuario_id:int, descricao:string, dia_fechamento:int, dia_pagto:int, conta_id:int, conta_apelido:string, criado_em:string, atualizado_em:string}
 */
final class CartaoRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** @return list<CartaoRow> */
    public function listarPorUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ca.id, ca.usuario_id, ca.descricao, ca.dia_fechamento, ca.dia_pagto,
                    ca.conta_id, c.apelido AS conta_apelido,
                    ca.criado_em, ca.atualizado_em
             FROM cartoes ca
             JOIN contas c ON c.id = ca.conta_id
             WHERE ca.usuario_id = :usuario_id
             ORDER BY ca.id'
        );
        $stmt->execute(['usuario_id' => $usuarioId]);
        return $stmt->fetchAll();
    }

    public function existeDescricao(int $usuarioId, string $descricao, ?int $excluirId = null): bool
    {
        $sql = 'SELECT 1 FROM cartoes
             WHERE usuario_id = :usuario_id AND lower(descricao) = lower(:descricao)';
        if ($excluirId !== null) {
            $sql .= ' AND id <> :excluir_id';
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $params = ['usuario_id' => $usuarioId, 'descricao' => $descricao];
        if ($excluirId !== null) {
            $params['excluir_id'] = $excluirId;
        }
        $stmt->execute($params);
        return $stmt->fetch() !== false;
    }

    /** @return CartaoRow|null */
    public function findByIdForUser(int $id, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ca.id, ca.usuario_id, ca.descricao, ca.dia_fechamento, ca.dia_pagto,
                    ca.conta_id, c.apelido AS conta_apelido,
                    ca.criado_em, ca.atualizado_em
             FROM cartoes ca
             JOIN contas c ON c.id = ca.conta_id
             WHERE ca.id = :id AND ca.usuario_id = :usuario_id'
        );
        $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function update(
        int $id,
        int $usuarioId,
        string $descricao,
        int $diaFechamento,
        int $diaPagto,
        int $contaId
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE cartoes
             SET descricao = :descricao, dia_fechamento = :dia_fechamento,
                 dia_pagto = :dia_pagto, conta_id = :conta_id, atualizado_em = now()
             WHERE id = :id AND usuario_id = :usuario_id'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':descricao', $descricao, PDO::PARAM_STR);
        $stmt->bindValue(':dia_fechamento', $diaFechamento, PDO::PARAM_INT);
        $stmt->bindValue(':dia_pagto', $diaPagto, PDO::PARAM_INT);
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function create(
        int $usuarioId,
        string $descricao,
        int $diaFechamento,
        int $diaPagto,
        int $contaId
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO cartoes (usuario_id, descricao, dia_fechamento, dia_pagto, conta_id)
             VALUES (:usuario_id, :descricao, :dia_fechamento, :dia_pagto, :conta_id)
             RETURNING id'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':descricao', $descricao, PDO::PARAM_STR);
        $stmt->bindValue(':dia_fechamento', $diaFechamento, PDO::PARAM_INT);
        $stmt->bindValue(':dia_pagto', $diaPagto, PDO::PARAM_INT);
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }
}
