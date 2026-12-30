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

    /** Remove todos os ajustes de sistema da conta (recalculados a cada importação). */
    public function deletarAjustesDaConta(int $contaId): void
    {
        $this->pdo->prepare(
            "DELETE FROM lancamentos
             WHERE conta_id = :conta_id AND origem = 'ajuste' AND importacao_id IS NOT NULL"
        )->execute(['conta_id' => $contaId]);
    }
}
