<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class LancamentoManualRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    public function inserirConta(int $usuarioId, int $contaId, string $data, int $valorCentavos, ?string $descricao, ?int $categoriaId): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, conta_id, categoria_id, data, descricao, valor_centavos, origem, importacao_id, chave_dedup)
             VALUES (:usuario_id, :conta_id, :categoria_id, :data, :descricao, :valor, 'manual', NULL, :chave) RETURNING id"
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'conta_id' => $contaId, 'categoria_id' => $categoriaId,
            'data' => $data, 'descricao' => $descricao,
            'valor' => $valorCentavos, 'chave' => 'manual:' . bin2hex(random_bytes(16))]);
        return (int)$stmt->fetchColumn();
    }

    public function criarEventoCartao(int $usuarioId, int $cartaoId, string $data, int $valorCentavos, int $parcelas, ?string $descricao, ?int $categoriaId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO eventos_cartao (usuario_id, cartao_id, data, valor_centavos, quantidade_parcelas, descricao, categoria_id)
             VALUES (:usuario_id, :cartao_id, :data, :valor, :parcelas, :descricao, :categoria_id) RETURNING id'
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'cartao_id' => $cartaoId, 'data' => $data,
            'valor' => $valorCentavos, 'parcelas' => $parcelas, 'descricao' => $descricao,
            'categoria_id' => $categoriaId]);
        return (int)$stmt->fetchColumn();
    }

    public function criarParcela(int $eventoId, int $numero, string $vencimento, int $valor, int $usuarioId, int $contaId, string $descricao, int $categoriaId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, conta_id, categoria_id, data, descricao, valor_centavos, origem, importacao_id, chave_dedup)
             VALUES (:usuario_id, :conta_id, :categoria_id, :data, :descricao, :valor, 'previsao_cartao', NULL, :chave) RETURNING id"
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'conta_id' => $contaId, 'data' => $vencimento,
            'descricao' => $descricao, 'valor' => $valor, 'categoria_id' => $categoriaId,
            'chave' => 'previsao-cartao:' . $eventoId . ':' . $numero]);
        $lancamentoId = (int) $stmt->fetchColumn();
        $parcela = $this->pdo->prepare(
            'INSERT INTO parcelas_cartao_previstas (evento_cartao_id, numero_parcela, vencimento, valor_centavos, lancamento_id)
             VALUES (:evento, :numero, :vencimento, :valor, :lancamento)'
        );
        $parcela->execute(['evento' => $eventoId, 'numero' => $numero, 'vencimento' => $vencimento,
            'valor' => $valor, 'lancamento' => $lancamentoId]);
    }
}
