<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use DateInterval;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base dos testes de integração: banco de teste real (Postgres), limpo
 * antes de cada caso. O bootstrap já garante DB_NAME *_test.
 */
abstract class TestCaseBase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec(
            'TRUNCATE parcelas_cartao_previstas, eventos_cartao, lancamentos, importacoes_extrato, cartoes, contas, categorias, credenciais, tokens_verificacao, usuarios RESTART IDENTITY CASCADE'
        );
        $_SESSION = [];
    }

    protected function pdo(): PDO
    {
        return Database::connection();
    }

    /** Cria um usuário direto no banco (sem AuthService) e devolve o id. */
    protected function criarUsuario(string $email, string $nome = 'Usuário Teste', bool $confirmado = true): int
    {
        $stmt = $this->pdo()->prepare(
            'INSERT INTO usuarios (nome, email, email_confirmado_em) VALUES (:nome, :email, :confirmado) RETURNING id'
        );
        $stmt->execute([
            'nome' => $nome,
            'email' => $email,
            'confirmado' => $confirmado ? (new DateTimeImmutable())->format('Y-m-d H:i:sP') : null,
        ]);
        return (int) $stmt->fetchColumn();
    }

    /** Cria um token de verificação válido (só o hash fica no banco). */
    protected function criarTokenValido(int $userId, string $tipo, string $tokenPlano, int $validadeHoras = 1): void
    {
        $stmt = $this->pdo()->prepare(
            'INSERT INTO tokens_verificacao (usuario_id, tipo, token_hash, expira_em)
             VALUES (:usuario_id, :tipo, :token_hash, :expira_em)'
        );
        $stmt->execute([
            'usuario_id' => $userId,
            'tipo' => $tipo,
            'token_hash' => hash('sha256', $tokenPlano),
            'expira_em' => (new DateTimeImmutable())->add(new DateInterval("PT{$validadeHoras}H"))->format('Y-m-d H:i:sP'),
        ]);
    }
}
