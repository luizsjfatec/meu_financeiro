<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOException;

/**
 * Categorias por usuário. `id` é a PK (ligada aos lançamentos);
 * `ordem` é só apresentação dentro do escopo (usuario_id, parent_id).
 *
 * @phpstan-type CategoriaRow array{id:int, usuario_id:int, parent_id:?int, nome:string, ordem:int, criado_em:string, atualizado_em:string}
 */
final class CategoriaRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** Todas as categorias do usuário, nível 1 primeiro, cada grupo por `ordem`. @return list<CategoriaRow> */
    public function listarPorUsuario(int $usuarioId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, parent_id, nome, ordem, criado_em, atualizado_em
             FROM categorias
             WHERE usuario_id = :usuario_id
             ORDER BY (parent_id IS NULL) DESC, ordem'
        );
        $stmt->execute(['usuario_id' => $usuarioId]);
        return $stmt->fetchAll();
    }

    /** @return CategoriaRow|null */
    public function findByIdForUser(int $id, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, parent_id, nome, ordem, criado_em, atualizado_em
             FROM categorias WHERE id = :id AND usuario_id = :usuario_id'
        );
        $stmt->execute(['id' => $id, 'usuario_id' => $usuarioId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Irmãos do escopo (mesmo parent_id, NULL = nível 1), por `ordem`. @return list<CategoriaRow> */
    public function listarIrmaos(int $usuarioId, ?int $parentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, parent_id, nome, ordem, criado_em, atualizado_em
             FROM categorias
             WHERE usuario_id = :usuario_id AND COALESCE(parent_id, 0) = :parent_id
             ORDER BY ordem'
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'parent_id' => $parentId ?? 0]);
        return $stmt->fetchAll();
    }

    public function proximaOrdem(int $usuarioId, ?int $parentId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(ordem), 0) + 1 FROM categorias
             WHERE usuario_id = :usuario_id AND COALESCE(parent_id, 0) = :parent_id'
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'parent_id' => $parentId ?? 0]);
        return (int) $stmt->fetchColumn();
    }

    public function existeNome(int $usuarioId, ?int $parentId, string $nome, ?int $excluirId = null): bool
    {
        $sql = 'SELECT 1 FROM categorias
                WHERE usuario_id = :usuario_id
                  AND COALESCE(parent_id, 0) = :parent_id
                  AND lower(nome) = lower(:nome)';
        $params = ['usuario_id' => $usuarioId, 'parent_id' => $parentId ?? 0, 'nome' => $nome];
        if ($excluirId !== null) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetch() !== false;
    }

    /** Busca por nome (case-insensitive) dentro do escopo; usada para reutilizar "Ajustes". @return CategoriaRow|null */
    public function buscarPorNome(int $usuarioId, ?int $parentId, string $nome): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, parent_id, nome, ordem, criado_em, atualizado_em
             FROM categorias
             WHERE usuario_id = :usuario_id AND COALESCE(parent_id, 0) = :parent_id
               AND lower(nome) = lower(:nome)
             LIMIT 1'
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'parent_id' => $parentId ?? 0, 'nome' => $nome]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(int $usuarioId, ?int $parentId, string $nome, int $ordem): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO categorias (usuario_id, parent_id, nome, ordem)
             VALUES (:usuario_id, :parent_id, :nome, :ordem) RETURNING id'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':parent_id', $parentId, $parentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':nome', $nome, PDO::PARAM_STR);
        $stmt->bindValue(':ordem', $ordem, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function rename(int $id, int $usuarioId, string $nome): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE categorias SET nome = :nome, atualizado_em = now()
             WHERE id = :id AND usuario_id = :usuario_id'
        );
        $stmt->execute(['nome' => $nome, 'id' => $id, 'usuario_id' => $usuarioId]);
    }

    /**
     * Troca `ordem` de duas categorias do mesmo usuário, numa transação.
     * Usa a sentinela 0 (livre: nenhum item persistido usa 0) para não
     * violar o índice único de `ordem` no meio da troca.
     */
    public function trocarOrdem(int $idA, int $ordemA, int $idB, int $ordemB, int $usuarioId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE categorias SET ordem = 0, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['id' => $idA, 'usuario_id' => $usuarioId]);
            $this->pdo->prepare('UPDATE categorias SET ordem = :ordem, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['ordem' => $ordemA, 'id' => $idB, 'usuario_id' => $usuarioId]);
            $this->pdo->prepare('UPDATE categorias SET ordem = :ordem, atualizado_em = now() WHERE id = :id AND usuario_id = :usuario_id')
                ->execute(['ordem' => $ordemB, 'id' => $idA, 'usuario_id' => $usuarioId]);
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
