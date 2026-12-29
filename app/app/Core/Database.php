<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/** Conexão PDO (singleton) montada só de variáveis de ambiente DB_*. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host = getenv('DB_HOST');
        $port = getenv('DB_PORT') ?: '5432';
        $name = getenv('DB_NAME');
        $user = getenv('DB_USER');
        $password = getenv('DB_PASSWORD');

        if (!$host || !$name || !$user || $password === false || $password === '') {
            throw new PDOException('Variáveis de ambiente do banco (DB_*) não configuradas.');
        }

        try {
            self::$pdo = new PDO(
                "pgsql:host={$host};port={$port};dbname={$name}",
                $user,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            // Não vaza DSN/credencial para a tela; detalhe só no log do servidor.
            error_log('Falha de conexão ao banco: ' . $e->getMessage());
            throw new PDOException('Não foi possível conectar ao banco de dados.');
        }

        return self::$pdo;
    }
}
