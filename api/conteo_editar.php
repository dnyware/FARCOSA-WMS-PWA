<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../src/Security/RbacService.php';
api_require_method('POST');

use WMS\Security\RbacService;

$input = api_body_json();
$modo  = strtoupper(trim((string)($input['modo'] ?? '')));
$noReg = (int)($input['noReg'] ?? 0);
$actor = api_actor($input);

$usuarioIdSesion = (int)($_SESSION['usuario_id'] ?? $_SESSION['UsuarioId'] ?? 0);
$rolSesion       = (string)($_SESSION['rol'] ?? $_SESSION['role_code'] ?? '');

if ($noReg <= 0 || !in_array($modo, ['EDITAR', 'ANULAR'], true)) {
    api_json(400, ['ok' => false, 'error' => 'Parámetros inválidos.']);
}

$pdo = db();
$permisoRequerido = $modo === 'ANULAR' ? 'CONTEO.ANULAR' : 'CONTEO.EDITAR';

if (!RbacService::tienePermiso($pdo, $usuarioIdSesion, $permisoRequerido, $rolSesion)) {
    api_json(403, ['ok' => false, 'error' => "Permiso denegado: requiere {$permisoRequerido}."]);
}

try {
    $pdo->beginTransaction();

    $stmtPrev = $pdo->prepare("SELECT * FROM dbo.WMS_Conteo_Detalle WITH (UPDLOCK, ROWLOCK) WHERE NoReg = :noReg");
    $stmtPrev->execute([':noReg' => $noReg]);
    $prev = $stmtPrev->fetch();

    if (!$prev) {
        $pdo->rollBack();
        api_json(404, ['ok' => false, 'error' => 'Registro no encontrado.']);
    }

    // Validar estado y tipo de inventario de la plantilla vinculada (si existe en InventarioConteo)
    $stmtRef = $pdo->prepare("
        SELECT TOP (1)
               pr.idNo_Referencia,
               UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) AS Division,
               UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, ''))))   AS Estado
          FROM dbo.InventarioConteo ic
         INNER JOIN dbo.PlantillaReferencia pr
                 ON pr.idNo_Referencia = ic.idNo_Referencia
         WHERE ic.idNo_general = :noReg
    ");
    $stmtRef->execute([':noReg' => $noReg]);
    $refRow = $stmtRef->fetch();

    if ($refRow) {
        $div = (string)($refRow['Division'] ?? '');
        if (!in_array($div, ['C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA'], true)) {
            $pdo->rollBack();
            api_json(403, ['ok' => false, 'error' => 'Tipo de inventario de plantilla no permitido (solo C o F).']);
        }
        $est = (string)($refRow['Estado'] ?? '');
        if (!in_array($est, ['P', 'A'], true)) {
            $pdo->rollBack();
            api_json(403, ['ok' => false, 'error' => "Plantilla en estado '{$est}': conteo histórico no modificable."]);
        }
    }

    if ($modo === 'ANULAR') {
        $motivo = trim((string)($input['motivo'] ?? ''));
        if ($motivo === '') {
            $pdo->rollBack();
            api_json(400, ['ok' => false, 'error' => 'El motivo de anulación es obligatorio.']);
        }

        $pdo->prepare("
            UPDATE dbo.WMS_Conteo_Detalle
               SET Estado = 'ANULADO',
                   MotivoAnulacion = :motivo,
                   UsuarioMod = :actor,
                   FechaMod = GETDATE()
             WHERE NoReg = :noReg
        ")->execute([':motivo' => $motivo, ':actor' => $actor, ':noReg' => $noReg]);

        $pdo->prepare("
            UPDATE ic
               SET EstadoRegistro = 'ANULADO',
                   MotivoAnulacion = :motivo
              FROM dbo.InventarioConteo ic
             INNER JOIN dbo.PlantillaReferencia pr
                     ON pr.idNo_Referencia = ic.idNo_Referencia
             WHERE ic.idNo_general = :noReg
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) IN ('P', 'A')
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) IN ('C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA')
        ")->execute([':motivo' => $motivo, ':noReg' => $noReg]);

        $estadoFinal = 'ANULADO';
        $cantFinal   = 0.0;
        $notaAudit   = $motivo;
    } else {
        $nota = trim((string)($input['nota'] ?? ''));
        if ($nota === '') {
            $pdo->rollBack();
            api_json(400, ['ok' => false, 'error' => 'La nota o motivo de edición es obligatorio.']);
        }

        $rack      = strtoupper(trim((string)($input['rack'] ?? $prev['Rack'])));
        $ubicacion = strtoupper(trim((string)($input['ubicacion'] ?? $prev['Ubicacion'])));
        $lote      = strtoupper(trim((string)($input['lote'] ?? 'DC'))) ?: 'DC';
        $c1        = array_key_exists('conteo1', $input) && $input['conteo1'] !== null ? (float)$input['conteo1'] : null;
        $c2        = array_key_exists('conteo2', $input) && $input['conteo2'] !== null ? (float)$input['conteo2'] : null;
        $c3        = array_key_exists('conteo3', $input) && $input['conteo3'] !== null ? (float)$input['conteo3'] : null;
        $cant      = (float)($input['cantidad'] ?? ($c3 ?? $c2 ?? $c1 ?? 0));

        $pdo->prepare("
            UPDATE dbo.WMS_Conteo_Detalle
               SET Rack = :rack,
                   Ubicacion = :ubicacion,
                   Lote = :lote,
                   Conteo1 = :c1,
                   Conteo2 = :c2,
                   Conteo3 = :c3,
                   Cantidad = :cant,
                   Nota = :nota,
                   UsuarioMod = :actor,
                   FechaMod = GETDATE()
             WHERE NoReg = :noReg
        ")->execute([
            ':rack'      => $rack,
            ':ubicacion' => $ubicacion,
            ':lote'      => $lote,
            ':c1'        => $c1,
            ':c2'        => $c2,
            ':c3'        => $c3,
            ':cant'      => $cant,
            ':nota'      => $nota,
            ':actor'     => $actor,
            ':noReg'     => $noReg,
        ]);

        $pdo->prepare("
            UPDATE ic
               SET Rack = :rack,
                   LocalizacionNombre = :ubicacion,
                   Lote = :lote,
                   Cantidad = :cant,
                   Nota = :nota
              FROM dbo.InventarioConteo ic
             INNER JOIN dbo.PlantillaReferencia pr
                     ON pr.idNo_Referencia = ic.idNo_Referencia
             WHERE ic.idNo_general = :noReg
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) IN ('P', 'A')
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) IN ('C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA')
        ")->execute([
            ':rack'      => $rack,
            ':ubicacion' => $ubicacion,
            ':lote'      => $lote,
            ':cant'      => $cant,
            ':nota'      => $nota,
            ':noReg'     => $noReg,
        ]);

        $estadoFinal = (string)($prev['Estado'] ?? 'ACTIVO');
        $cantFinal   = $cant;
        $notaAudit   = $nota;
    }

    $stmtAudit = $pdo->prepare("
        INSERT INTO dbo.WMS_Conteo_Auditoria (NoReg, clientUuid, Accion, Usuario, Motivo, SnapshotAntes, FechaHora)
        VALUES (:noReg, :uuid, :accion, :actor, :motivo, :snap, GETDATE());
        SELECT CAST(SCOPE_IDENTITY() AS INT) AS auditId;
    ");
    $stmtAudit->execute([
        ':noReg'  => $noReg,
        ':uuid'   => $prev['clientUuid'] ?? null,
        ':accion' => $modo,
        ':actor'  => $actor,
        ':motivo' => $notaAudit,
        ':snap'   => json_encode($prev, JSON_UNESCAPED_UNICODE),
    ]);
    $auditId = (int)($stmtAudit->fetchColumn() ?: 0);

    $pdo->commit();

    api_json(200, [
        'ok'               => true,
        'noReg'            => $noReg,
        'estado'           => $estadoFinal,
        'cantidadEfectiva' => $cantFinal,
        'auditId'          => $auditId,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_json(500, ['ok' => false, 'error' => 'Error al guardar cambios en SQL Server.']);
}