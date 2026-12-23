<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'localhost';
    $port = getenv('DB_PORT') ?: '1433';
    $name = getenv('DB_NAME') ?: 'WMSApp_FARCOSA';
    $user = getenv('DB_USER') ?: 'sa';
    $pass = getenv('DB_PASS') ?: 'Farcosa1.*';

    $dsn = "sqlsrv:Server={$host},{$port};Database={$name};TrustServerCertificate=Yes";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}