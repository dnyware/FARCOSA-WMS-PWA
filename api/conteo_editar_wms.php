<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../src/Security/RbacService.php';
api_require_method('POST');

use WMS\Security\RbacService;

if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
    @session_start();
}

$input = api_body_json();
$modo  = strtoupper(trim((string)($input['modo'] ?? '')));
$noReg = (int)($input['noReg'] ?? 0);
$actor = api_actor($input);

$sesionUser      = is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : [];
$usuarioIdSesion = (int)(
    $_SESSION['usuario_id']
    ?? $_SESSION['UsuarioId']
    ?? $sesionUser['UsuarioId']
    ?? $sesionUser['usuarioId']
    ?? 0
);
$rolSesion = strtoupper(trim((string)(
    $_SESSION['rol']
    ?? $_SESSION['role_code']
    ?? $sesionUser['RolCodigo']
    ?? $sesionUser['rolCodigo']
    ?? ''
)));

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

    $stmtPrev = $pdo->prepare(
        'SELECT TOP (1) *
           FROM dbo.InventarioConteo WITH (UPDLOCK, ROWLOCK)
          WHERE idNo_general = :noReg'
    );
    $stmtPrev->execute([':noReg' => $noReg]);
    $prev = $stmtPrev->fetch();

    if (!$prev) {
        $pdo->rollBack();
        api_json(404, ['ok' => false, 'error' => 'Registro no encontrado.']);
    }

    $idRef = (int)($prev['idNo_Referencia'] ?? 0);
    $stmtPlantilla = $pdo->prepare("
        SELECT TOP (1)
               idNo_Referencia,
               UPPER(LTRIM(RTRIM(COALESCE(Estado, ''))))   AS Estado,
               UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) AS Division
          FROM dbo.PlantillaReferencia WITH (UPDLOCK, ROWLOCK)
         WHERE idNo_Referencia = :idRef
    ");
    $stmtPlantilla->execute([':idRef' => $idRef]);
    $plantilla = $stmtPlantilla->fetch();

    if (!$plantilla) {
        $pdo->rollBack();
        api_json(404, ['ok' => false, 'error' => 'Plantilla vinculada no encontrada.']);
    }

    $estadoPlantilla   = (string)($plantilla['Estado'] ?? '');
    $divisionPlantilla = (string)($plantilla['Division'] ?? '');

    if (!in_array($divisionPlantilla, ['C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA'], true)) {
        $pdo->rollBack();
        api_json(403, ['ok' => false, 'error' => 'Tipo de inventario de plantilla no permitido (solo CONSUMO o FARMACO).']);
    }

    if (!in_array($estadoPlantilla, ['P', 'A'], true)) {
        $pdo->rollBack();
        api_json(409, [
            'ok'    => false,
            'error' => "Plantilla #{$idRef} en estado '{$estadoPlantilla}': cerrada o histórica, no se permite editar ni anular.",
        ]);
    }

    $antesJson = json_encode($prev, JSON_UNESCAPED_UNICODE);

    if ($modo === 'ANULAR') {
        $motivo = trim((string)($input['motivo'] ?? ''));
        if ($motivo === '') {
            $pdo->rollBack();
            api_json(400, ['ok' => false, 'error' => 'El motivo de anulación es obligatorio.']);
        }

        $stmtUpd = $pdo->prepare("
            UPDATE ic
               SET EstadoRegistro  = 'ANULADO',
                   AnuladoPor      = :actor,
                   FechaAnulacion  = SYSUTCDATETIME(),
                   MotivoAnulacion = :motivo
              FROM dbo.InventarioConteo ic
             INNER JOIN dbo.PlantillaReferencia pr
                     ON pr.idNo_Referencia = ic.idNo_Referencia
             WHERE ic.idNo_general = :noReg
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) IN ('P', 'A')
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) IN ('C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA')
        ");
        $stmtUpd->execute([
            ':actor'  => substr($actor, 0, 20),
            ':motivo' => substr($motivo, 0, 200),
            ':noReg'  => $noReg,
        ]);

        if ($stmtUpd->rowCount() === 0) {
            $pdo->rollBack();
            api_json(409, ['ok' => false, 'error' => 'No se pudo anular: la plantilla cambió de estado o no está habilitada.']);
        }

        $estadoFinal = 'ANULADO';
        $cantFinal   = 0.0;
        $notaAudit   = $motivo;
    } else {
        $nota = trim((string)($input['nota'] ?? ''));
        if ($nota === '') {
            $pdo->rollBack();
            api_json(400, ['ok' => false, 'error' => 'La nota o motivo de edición es obligatorio.']);
        }

        $rack      = strtoupper(substr(trim((string)($input['rack'] ?? $prev['Rack'] ?? '')), 0, 15));
        $ubicacion = strtoupper(substr(trim((string)($input['ubicacion'] ?? $prev['LocalizacionNombre'] ?? '')), 0, 12));
        $lote      = strtoupper(substr(trim((string)($input['lote'] ?? $prev['Lote'] ?? 'ND')), 0, 20)) ?: 'ND';
        $c1        = array_key_exists('conteo1', $input) && $input['conteo1'] !== null ? (float)$input['conteo1'] : null;
        $c2        = array_key_exists('conteo2', $input) && $input['conteo2'] !== null ? (float)$input['conteo2'] : null;
        $c3        = array_key_exists('conteo3', $input) && $input['conteo3'] !== null ? (float)$input['conteo3'] : null;
        $cant      = (float)($input['cantidad'] ?? ($c3 ?? $c2 ?? $c1 ?? $prev['Cantidad'] ?? 0));

        $stmtUpd = $pdo->prepare("
            UPDATE ic
               SET Rack               = :rack,
                   LocalizacionNombre = :ubicacion,
                   Lote               = :lote,
                   Cantidad           = :cant,
                   Nota               = :nota
              FROM dbo.InventarioConteo ic
             INNER JOIN dbo.PlantillaReferencia pr
                     ON pr.idNo_Referencia = ic.idNo_Referencia
             WHERE ic.idNo_general = :noReg
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Estado, '')))) IN ('P', 'A')
               AND UPPER(LTRIM(RTRIM(COALESCE(pr.Division, '')))) IN ('C', 'CONSUMO', 'F', 'FARMACO', 'FÁRMACO', 'FARMA')
        ");
        $stmtUpd->execute([
            ':rack'      => $rack !== '' ? $rack : null,
            ':ubicacion' => $ubicacion,
            ':lote'      => $lote,
            ':cant'      => $cant,
            ':nota'      => substr($nota, 0, 250),
            ':noReg'     => $noReg,
        ]);

        if ($stmtUpd->rowCount() === 0) {
            $pdo->rollBack();
            api_json(409, ['ok' => false, 'error' => 'No se pudo editar: la plantilla cambió de estado o no está habilitada.']);
        }

        $estadoFinal = (string)($prev['EstadoRegistro'] ?? 'ACTIVO');
        $cantFinal   = $cant;
        $notaAudit   = $nota;
    }

    $stmtAfter = $pdo->prepare('SELECT TOP (1) * FROM dbo.InventarioConteo WHERE idNo_general = :noReg');
    $stmtAfter->execute([':noReg' => $noReg]);
    $despuesJson = json_encode($stmtAfter->fetch() ?: [], JSON_UNESCAPED_UNICODE);

    $stmtAudit = $pdo->prepare("
        INSERT INTO dbo.InventarioConteoAudit (
            idNo_general, Accion, Usuario, RolCodigo, Motivo, DatosAnteriores, DatosNuevos
        )
        VALUES (
            :idNoGeneral, :accion, :usuario, :rolCodigo, :motivo, :antes, :despues
        )
    ");
    $stmtAudit->execute([
        ':idNoGeneral' => $noReg,
        ':accion'      => $modo,
        ':usuario'     => substr($actor, 0, 20),
        ':rolCodigo'   => substr($rolSesion !== '' ? $rolSesion : 'ADMIN', 0, 20),
        ':motivo'      => substr($notaAudit, 0, 200),
        ':antes'       => $antesJson,
        ':despues'     => $despuesJson,
    ]);
    $stmtAudit->closeCursor();

    $auditId = (int)($pdo->lastInsertId() ?: 0);
    if ($auditId === 0) {
        $auditId = (int)($pdo->query('SELECT CAST(SCOPE_IDENTITY() AS INT)')->fetchColumn() ?: 0);
    }

    $pdo->commit();

    api_json(200, [
        'ok'               => true,
        'noReg'            => $noReg,
        'estado'           => $estadoFinal,
        'cantidadEfectiva' => $cantFinal,
        'auditId'          => $auditId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    api_json(500, [
        'ok'     => false,
        'error'  => 'Error al guardar cambios en SQL Server.',
        'detail' => $e->getMessage(),
    ]);
}