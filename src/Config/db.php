<?php
declare(strict_types=1);

function loadEnvIfNeeded(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if (getenv($k) === false && !isset($_ENV[$k])) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
        }
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    loadEnvIfNeeded(dirname(__DIR__, 2) . '/.env');

    $host = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'localhost';
    $port = $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '1433';
    $name = $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'WMSApp_FARCOSA';
    $user = $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'sa';
    $pass = $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: 'Farcosa1.*';

    $dsn = "sqlsrv:Server={$host},{$port};Database={$name};TrustServerCertificate=Yes";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}