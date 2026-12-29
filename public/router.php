<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicDir = __DIR__;
$projectDir = dirname($publicDir);

// 1. Resolver peticiones /api/* hacia la carpeta api/ de la raíz del proyecto
if (str_starts_with($uri, '/api/')) {
    $relPath = substr($uri, 5); // quita '/api/'
    $relPath = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');

    $apiDir = realpath($projectDir . '/api');
    $target = $apiDir ? realpath($apiDir . '/' . $relPath) : false;

    if ($apiDir && $target && str_starts_with($target, $apiDir . DIRECTORY_SEPARATOR) && is_file($target)) {
        require $target;
        return true;
    }

    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Endpoint API no encontrado.'], JSON_UNESCAPED_UNICODE);
    return true;
}

// 2. Servir archivos estáticos existentes en public/ (CSS, JS, imágenes, manifest, sw.js)
if ($uri !== '/') {
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $uri), '/');
    $publicReal = realpath($publicDir);
    $staticFile = $publicReal ? realpath($publicReal . '/' . $cleanRel) : false;

    if ($publicReal && $staticFile && str_starts_with($staticFile, $publicReal . DIRECTORY_SEPARATOR) && is_file($staticFile)) {
        return false;
    }
}

// 3. Front controller para rutas de aplicación (?r=...)
require $publicDir . '/index.php';
return true;