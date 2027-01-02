<?php
declare(strict_types=1);

function loadEnvIfNeeded(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $parts = explode('=', $trimmed, 2);
        if (count($parts) !== 2) {
            continue;
        }
        $key = trim($parts[0]);
        $val = trim($parts[1]);
        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
            $_ENV[$key] = $val;
            putenv($key . '=' . $val);
        }
    }
}

function envRequired(string $key): string
{
    $val = $_ENV[$key] ?? getenv($key);
    if ($val === false || $val === null || trim((string)$val) === '') {
        throw new RuntimeException("Variable de entorno obligatoria no configurada: {$key}");
    }
    return trim((string)$val);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    loadEnvIfNeeded(dirname(__DIR__, 2) . '/.env');

    $host = envRequired('DB_HOST');
    $port = (string)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '1433');
    $name = envRequired('DB_NAME');
    $user = envRequired('DB_USER');
    $pass = envRequired('DB_PASS');
    $trustCert = strtoupper((string)($_ENV['DB_TRUST_SERVER_CERT'] ?? getenv('DB_TRUST_SERVER_CERT') ?: 'NO'));
    $trustFlag = in_array($trustCert, ['1', 'TRUE', 'YES'], true) ? 'Yes' : 'No';

    $dsn = "sqlsrv:Server={$host},{$port};Database={$name};TrustServerCertificate={$trustFlag}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}