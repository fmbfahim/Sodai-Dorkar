<?php

namespace Core;

use PDO;
use PDOException;

class Database {
    /**
     * Shared lazy PDO connection pool per PHP request.
     * - Connections are ONLY opened on the first actual query (cached hits use 0 MySQL connections!)
     * - Reuses 1 single connection across all Models/Controllers in a request
     * - Retries gracefully on transient max_user_connections (1203) / Too many connections (1040)
     *
     * @var array<string, PDO>
     */
    private static array $pool = [];

    private ?PDO $connection = null;
    private array $config;
    private string $poolKey;

    public function __construct($config) {
        $this->config = is_array($config) ? $config : [];
        $this->poolKey = implode('|', [
            $this->config['host'] ?? 'localhost',
            $this->config['port'] ?? '3306',
            $this->config['dbname'] ?? '',
            $this->config['user'] ?? '',
        ]);

        // Reuse already-open connection if present, otherwise connect lazily on first query!
        if (isset(self::$pool[$this->poolKey])) {
            $this->connection = self::$pool[$this->poolKey];
        }
    }

    protected function ensureConnected(): PDO {
        if ($this->connection !== null) {
            return $this->connection;
        }
        if (isset(self::$pool[$this->poolKey])) {
            $this->connection = self::$pool[$this->poolKey];
            return $this->connection;
        }
        $this->connect();
        return $this->connection;
    }

    protected function connect() {
        $host   = $this->config['host'] ?? 'localhost';
        $port   = $this->config['port'] ?? '3306';
        $dbname = $this->config['dbname'] ?? '';
        $dsn    = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

        $lastException = null;
        $delaysUs = [150000, 350000]; // Retry up to 2 times on transient connection spike (150ms, 350ms)

        for ($attempt = 0; $attempt <= count($delaysUs); $attempt++) {
            try {
                $this->connection = new PDO($dsn, $this->config['user'] ?? '', $this->config['password'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 10,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                self::$pool[$this->poolKey] = $this->connection;
                return;
            } catch (PDOException $e) {
                $lastException = $e;
                $msg = $e->getMessage();
                $code = (int)($e->errorInfo[1] ?? $e->getCode());
                $isTransient = in_array($code, [1040, 1203, 2002, 2006], true)
                    || str_contains($msg, 'max_user_connections')
                    || str_contains($msg, 'Too many connections');

                if ($isTransient && isset($delaysUs[$attempt])) {
                    usleep($delaysUs[$attempt]);
                    continue;
                }
                break;
            }
        }

        error_log("Database Connection Failed: " . ($lastException ? $lastException->getMessage() : 'Unknown error'));
        http_response_code(503);
        header('Retry-After: 5');
        die("সার্ভার বর্তমানে ব্যস্ত রয়েছে। অনুগ্রহ করে কয়েক সেকেন্ড পর আবার চেষ্টা করুন।");
    }

    protected function isConnectionLost(PDOException $e): bool {
        $code = $e->errorInfo[1] ?? 0;
        $msg = $e->getMessage();
        return $code == 2006 || $code == 2013
            || str_contains($msg, '2006')
            || str_contains($msg, 'server has gone away')
            || str_contains($msg, 'Lost connection');
    }

    public function query($query, $params = []) {
        $conn = $this->ensureConnected();
        try {
            $statement = $conn->prepare($query);
            $statement->execute($params);
            return $statement;
        } catch (PDOException $e) {
            if ($this->isConnectionLost($e)) {
                unset(self::$pool[$this->poolKey]);
                $this->connection = null;
                $conn = $this->ensureConnected();
                $statement = $conn->prepare($query);
                $statement->execute($params);
                return $statement;
            }
            throw $e;
        }
    }

    public function lastInsertId() {
        return $this->ensureConnected()->lastInsertId();
    }

    public function getConnection() {
        $conn = $this->ensureConnected();
        return $conn;
    }
}
