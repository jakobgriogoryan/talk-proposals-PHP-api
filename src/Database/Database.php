<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\Config;
use PDO;
use PDOException;

/**
 * Database connection manager with transaction support.
 */
final class Database
{
    private PDO $pdo;
    private int $transactionLevel = 0;

    public function __construct(Config $config)
    {
        $this->connect($config);
    }

    private function connect(Config $config): void
    {
        $driver = $config->get('database.connection', 'mysql');
        $host = $config->get('database.host', '127.0.0.1');
        $port = $config->get('database.port', 3306);
        $database = $config->get('database.database', 'talk_proposals_monolith');
        $username = $config->get('database.username', 'root');
        $password = $config->get('database.password', '');

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $driver,
            $host,
            $port,
            $database
        );

        try {
            $this->pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new DatabaseException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function beginTransaction(): bool
    {
        if ($this->transactionLevel === 0) {
            $result = $this->pdo->beginTransaction();
            if ($result) {
                $this->transactionLevel = 1;
            }
            return $result;
        }
        $this->transactionLevel++;
        return true;
    }

    public function commit(): bool
    {
        if ($this->transactionLevel === 0) {
            return false;
        }
        if ($this->transactionLevel === 1) {
            $this->transactionLevel = 0;
            return $this->pdo->commit();
        }
        $this->transactionLevel--;
        return true;
    }

    public function rollBack(): bool
    {
        if ($this->transactionLevel === 0) {
            return false;
        }
        if ($this->transactionLevel === 1) {
            $this->transactionLevel = 0;
            return $this->pdo->rollBack();
        }
        $this->transactionLevel--;
        return true;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function lastInsertId(): string
    {
        return $this->pdo->lastInsertId();
    }
}

final class DatabaseException extends \RuntimeException
{
}
