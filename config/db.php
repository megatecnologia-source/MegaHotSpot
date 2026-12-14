<?php
/**
 * config/db.php
 * Conexão PDO singleton usando exclusivamente variáveis de ambiente.
 */

require_once __DIR__ . '/env.php';

class DB
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $host = trim((string) getenv('DB_HOST'));
            $db   = trim((string) getenv('DB_NAME'));
            $user = trim((string) getenv('DB_USER'));
            $pass = (string) getenv('DB_PASS');

            if ($host === '' || $db === '' || $user === '' || $pass === '') {
                throw new Exception("Falha na conexão com o banco de dados.");
            }

            $charset = 'utf8mb4';
            $dsn = "mysql:host={$host};dbname={$db};charset={$charset}";

            try {
                self::$instance = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
            } catch (PDOException $e) {
                throw new Exception("Falha na conexão com o banco de dados.");
            }
        }

        return self::$instance;
    }
}
