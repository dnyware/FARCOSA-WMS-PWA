<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../src/Security/ConteoGuard.php';

use WMS\Security\ConteoGuard;

header('Content-Type: application/json; charset=utf-8');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $raw = file_get_contents('php://input') ?: '';
    $in  = json_decode($raw, true);
    if (!is_array($in)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Payload JSON inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $plantillaId = (int)($in['plantillaId'] ?? $in['plantilla'] ?? 0);
    $nuevoEstado = (string)($in['estado'] ?? '');

    $rolSesion   = (string)($_SESSION['rol'] ?? $_SESSION['role_code'] ?? '');
    $rolEfectivo = $rolSesion !== '' ? $rolSesion : (string)($in['rol'] ?? '');

    $pdo = db();
    $check = ConteoGuard::assertTransicionEstadoPlantilla($pdo, $plantillaId, $nuevoEstado, $rolEfectivo);

    $estadoDb = $check['nuevo_estado'] === 'CERRADO' ? 'C' : 'P';

    $stmt = $pdo->prepare("
        UPDATE dbo.PlantillaReferencia
           SET Estado = ?
         WHERE idNo_Referencia = ?
    ");
    $stmt->execute([$estadoDb, $plantillaId]);

    echo json_encode([
        'ok'           => true,
        'plantillaId'  => $plantillaId,
        'estado'       => $check['nuevo_estado'],
        'estado_db'    => $estadoDb,
        'rol_validado' => $check['rol'],
    ], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $e) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al cambiar estado: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}