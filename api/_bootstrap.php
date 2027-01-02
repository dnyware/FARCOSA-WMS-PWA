<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Config/db.php';

function api_json(int $status, array $payload): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function api_require_method(string $method): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($method)) {
        api_json(405, ['ok' => false, 'error' => 'Método no permitido.']);
    }
}

function api_body_json(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function api_actor(array $input = []): string
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        @session_start();
    }
    $user = $_SESSION['usuario'] ?? $_SESSION['user'] ?? ($input['usuario'] ?? 'WEB_ADMIN');
    if (is_array($user)) {
        $user = $user['Usuario'] ?? 'WEB_ADMIN';
    }
    return strtoupper(trim((string)$user)) ?: 'WEB_ADMIN';
}