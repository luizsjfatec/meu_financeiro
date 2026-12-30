<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Controle de importações de extratos. Guarda o conteúdo bruto (BYTEA)
 * e os dados decodificados (JSONB) de cada upload, para auditoria.
 *
 * @phpstan-type ImportacaoRow array{id:int, usuario_id:int, conta_id:int, criado_em:string, data_inicial:?string, data_final:?string, saldo_inicial_centavos:?int, saldo_final_centavos:?int, formato_detectado:string, nome_arquivo:string, tamanho_bytes:int, hash_arquivo:string, status:string, qtd_lancamentos:int, qtd_duplicados:int, erro:?string}
 */
final class ImportacaoExtratoRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    public function inserir(
        int $usuarioId,
        int $contaId,
        ?string $dataInicial,
        ?string $dataFinal,
        ?int $saldoInicialCentavos,
        ?int $saldoFinalCentavos,
        string $formato,
        string $nomeArquivo,
        int $tamanhoBytes,
        string $hashArquivo,
        string $conteudoBruto,
        string $dadosJson,
        string $status,
        int $qtdLancamentos,
        int $qtdDuplicados
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO importacoes_extrato
                (usuario_id, conta_id, data_inicial, data_final, saldo_inicial_centavos,
                 saldo_final_centavos, formato_detectado, nome_arquivo, tamanho_bytes,
                 hash_arquivo, conteudo_bruto, dados_json, status, qtd_lancamentos, qtd_duplicados)
             VALUES (:usuario_id, :conta_id, :data_inicial, :data_final, :saldo_inicial,
                     :saldo_final, :formato, :nome_arquivo, :tamanho_bytes,
                     :hash_arquivo, :conteudo_bruto, :dados_json, :status, :qtd_lancamentos, :qtd_duplicados)
             RETURNING id'
        );
        $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->bindValue(':data_inicial', $dataInicial, $dataInicial === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':data_final', $dataFinal, $dataFinal === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':saldo_inicial', $saldoInicialCentavos, $saldoInicialCentavos === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':saldo_final', $saldoFinalCentavos, $saldoFinalCentavos === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':formato', $formato, PDO::PARAM_STR);
        $stmt->bindValue(':nome_arquivo', $nomeArquivo, PDO::PARAM_STR);
        $stmt->bindValue(':tamanho_bytes', $tamanhoBytes, PDO::PARAM_INT);
        $stmt->bindValue(':hash_arquivo', $hashArquivo, PDO::PARAM_STR);
        $stmt->bindValue(':conteudo_bruto', $conteudoBruto, PDO::PARAM_LOB);
        $stmt->bindValue(':dados_json', $dadosJson, PDO::PARAM_STR);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':qtd_lancamentos', $qtdLancamentos, PDO::PARAM_INT);
        $stmt->bindValue(':qtd_duplicados', $qtdDuplicados, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function atualizarContadores(int $id, int $qtdLancamentos, int $qtdDuplicados): void
    {
        $this->pdo->prepare(
            'UPDATE importacoes_extrato SET qtd_lancamentos = :qtd, qtd_duplicados = :dup WHERE id = :id'
        )->execute(['qtd' => $qtdLancamentos, 'dup' => $qtdDuplicados, 'id' => $id]);
    }

    public function atualizarStatus(int $id, string $status): void
    {
        $this->pdo->prepare(
            'UPDATE importacoes_extrato SET status = :status WHERE id = :id'
        )->execute(['status' => $status, 'id' => $id]);
    }

    /** Todas as importações da conta, em ordem cronológica de período (âncoras de gap). @return list<ImportacaoRow> */
    public function listarPorConta(int $contaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, conta_id, criado_em, data_inicial, data_final,
                    saldo_inicial_centavos, saldo_final_centavos, formato_detectado,
                    nome_arquivo, tamanho_bytes, hash_arquivo, status,
                    qtd_lancamentos, qtd_duplicados, erro
             FROM importacoes_extrato
             WHERE conta_id = :conta_id
             ORDER BY data_inicial NULLS LAST, data_final NULLS LAST, id'
        );
        $stmt->execute(['conta_id' => $contaId]);
        return $stmt->fetchAll();
    }

    /** Últimas importações da conta (histórico exibido na edição). @return list<ImportacaoRow> */
    public function listarRecentesPorConta(int $contaId, int $limite = 10): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, usuario_id, conta_id, criado_em, data_inicial, data_final,
                    saldo_inicial_centavos, saldo_final_centavos, formato_detectado,
                    nome_arquivo, tamanho_bytes, hash_arquivo, status,
                    qtd_lancamentos, qtd_duplicados, erro
             FROM importacoes_extrato
             WHERE conta_id = :conta_id
             ORDER BY criado_em DESC, id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':conta_id', $contaId, PDO::PARAM_INT);
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
