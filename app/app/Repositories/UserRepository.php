<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/** @phpstan-type UserRow array{id:int, nome:string, email:string, email_confirmado_em:?string, criado_em:string, atualizado_em:string} */
final class UserRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** @return UserRow|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM usuarios WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Busca sem distinção de maiúsculas/minúsculas (e-mail já normalizado na gravação). */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM usuarios WHERE lower(email) = lower(:email)');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $nome, string $email): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO usuarios (nome, email) VALUES (:nome, :email) RETURNING id');
        $stmt->execute(['nome' => $nome, 'email' => $email]);
        return (int) $stmt->fetchColumn();
    }

    public function markEmailConfirmed(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE usuarios SET email_confirmado_em = now(), atualizado_em = now() WHERE id = :id'
        );
        $stmt->execute(['id' => $userId]);
    }

    /** Troca o e-mail e desmarca a confirmação: o novo endereço precisa ser confirmado. */
    public function updateEmail(int $userId, string $email): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE usuarios SET email = :email, email_confirmado_em = NULL, atualizado_em = now() WHERE id = :id'
        );
        $stmt->execute(['email' => $email, 'id' => $userId]);
    }
}
