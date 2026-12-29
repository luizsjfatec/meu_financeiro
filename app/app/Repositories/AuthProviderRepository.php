<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class AuthProviderRepository
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::connection();
    }

    /** Credencial local (e-mail/senha) de um usuário, se houver. */
    public function findLocalByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM credenciais WHERE usuario_id = :usuario_id AND provider = 'local'"
        );
        $stmt->execute(['usuario_id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findGoogleBySubject(string $subject): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM credenciais WHERE provider = 'google' AND google_subject = :subject"
        );
        $stmt->execute(['subject' => $subject]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createLocal(int $userId, string $senhaHash): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO credenciais (usuario_id, provider, senha_hash) VALUES (:usuario_id, 'local', :senha_hash)"
        );
        $stmt->execute(['usuario_id' => $userId, 'senha_hash' => $senhaHash]);
    }

    /** @param array{usuario_id:int, provider:string, google_subject:string} $row */
    public function createGoogle(int $userId, string $subject): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO credenciais (usuario_id, provider, google_subject) VALUES (:usuario_id, 'google', :subject)"
        );
        $stmt->execute(['usuario_id' => $userId, 'subject' => $subject]);
    }

    public function updateLocalPassword(int $userId, string $senhaHash): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE credenciais SET senha_hash = :senha_hash WHERE usuario_id = :usuario_id AND provider = 'local'"
        );
        $stmt->execute(['senha_hash' => $senhaHash, 'usuario_id' => $userId]);
    }

    public function findGoogleByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM credenciais WHERE usuario_id = :usuario_id AND provider = 'google'"
        );
        $stmt->execute(['usuario_id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function deleteGoogleByUserId(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM credenciais WHERE usuario_id = :usuario_id AND provider = 'google'"
        );
        $stmt->execute(['usuario_id' => $userId]);
    }
}
