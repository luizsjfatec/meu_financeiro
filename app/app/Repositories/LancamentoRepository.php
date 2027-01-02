<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Movimentos do fluxo de caixa. Escrita só via Service; a inserção
 * respeita a unicidade de `chave_dedup` (ON CONFLICT DO NOTHING) para
 * não duplicar movimentos em importações sobrepostas.
 */
final class LancamentoRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /**
     * Insere um movimento; devolve false se `chave_dedup` já existia
     * (duplicado, ignorado silenciosamente).
     */
    public function inserir(
        int $usuarioId,
        int $contaId,
        ?int $categoriaId,
        string $data,
        string $descricao,
        int $valorCentavos,
        string $origem,
        ?int $importacaoId,
        string $chaveDedup
    ): bool {
        $stmt = $this->pdo->prepare(
            'INSERT INTO lancamentos
                (usuario_id, conta_id, categoria_id, data, descricao, valor_centavos, origem, importacao_id, chave_dedup)
             VALUES (:usuario_id, :conta_id, :categoria_id, :data, :descricao, :valor_centavos, :origem, :importacao_id, :chave_dedup)
             ON CONFLICT (usuario_id, conta_id, chave_dedup) DO NOTHING
             RETURNING id'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->bindValue(':categoria_id', $categoriaId, $categoriaId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':data', $data, PDO::PARAM_STR);
        $stmt->bindValue(':descricao', $descricao, PDO::PARAM_STR);
        $stmt->bindValue(':valor_centavos', $valorCentavos, PDO::PARAM_INT);
        $stmt->bindValue(':origem', $origem, PDO::PARAM_STR);
        $stmt->bindValue(':importacao_id', $importacaoId, $importacaoId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':chave_dedup', $chaveDedup, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Lançamentos de extrato já existentes para o mesmo (data, valor) —
     * candidatos a duplicado independente do formato original (chaves
     * legadas `fitid:`/`mov:` não bloqueiam a detecção por equivalência
     * data+valor+descrição normalizada no Service). Devolve id e
     * descrição em ordem de inserção, para o Service poder manter as
     * primeiras ocorrências e remover o excesso pré-existente.
     *
     * @return list<array{id:int, descricao:string}>
     */
    public function buscarEquivalentesExistentes(int $usuarioId, int $contaId, string $data, int $valorCentavos): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, descricao FROM lancamentos
              WHERE usuario_id = :usuario_id AND conta_id = :conta_id
                AND data = :data AND valor_centavos = :valor_centavos AND origem = 'extrato'
              ORDER BY id"
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->bindValue(':data', $data, PDO::PARAM_STR);
        $stmt->bindValue(':valor_centavos', $valorCentavos, PDO::PARAM_INT);
        $stmt->execute();
        return array_values(array_map(
            static fn (array $linha): array => ['id' => (int) $linha['id'], 'descricao' => (string) ($linha['descricao'] ?? '')],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        ));
    }

    /**
     * Remove lançamentos de extrato da conta/usuário pelos ids (excesso
     * de duplicatas pré-existentes detectado na reimportação). Devolve
     * quantos foram removidos. Nunca toca em outras origens.
     *
     * @param list<int> $ids
     */
    public function deletarPorIds(int $usuarioId, int $contaId, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "DELETE FROM lancamentos
              WHERE usuario_id = ? AND conta_id = ? AND origem = 'extrato' AND id IN ($placeholders)"
        );
        $stmt->execute([$usuarioId, $contaId, ...$ids]);
        return $stmt->rowCount();
    }

    /** Remove todos os ajustes de sistema da conta (recalculados a cada importação). */
    public function deletarAjustesDaConta(int $contaId): void
    {
        $this->pdo->prepare(
            "DELETE FROM lancamentos
             WHERE conta_id = :conta_id AND origem = 'ajuste' AND importacao_id IS NOT NULL"
        )->execute(['conta_id' => $contaId]);
    }
}
