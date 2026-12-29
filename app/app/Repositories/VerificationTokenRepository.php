<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use DateTimeImmutable;
use PDO;

final class VerificationTokenRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** Grava apenas o hash SHA-256 do token; o texto claro fica só no e-mail. */
    public function create(int $userId, string $tipo, string $tokenHash, DateTimeImmutable $expiraEm): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tokens_verificacao (usuario_id, tipo, token_hash, expira_em)
             VALUES (:usuario_id, :tipo, :token_hash, :expira_em)'
        );
        $stmt->execute([
            'usuario_id' => $userId,
            'tipo' => $tipo,
            'token_hash' => $tokenHash,
            'expira_em' => $expiraEm->format('Y-m-d H:i:sP'),
        ]);
    }

    public function findValid(string $tokenHash, string $tipo): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM tokens_verificacao
             WHERE token_hash = :token_hash AND tipo = :tipo
               AND usado_em IS NULL AND expira_em > now()'
        );
        $stmt->execute(['token_hash' => $tokenHash, 'tipo' => $tipo]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function markUsed(int $tokenId): void
    {
        $stmt = $this->pdo->prepare('UPDATE tokens_verificacao SET usado_em = now() WHERE id = :id');
        $stmt->execute(['id' => (int) $tokenId]);
    }
}
