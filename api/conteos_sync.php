<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Use POST.']);
    exit;
}

$serverName = getenv('DB_HOST') ?: '127.0.0.1';
$database   = getenv('DB_NAME') ?: 'WMSApp_FARCOSA';
$username   = getenv('DB_USER') ?: 'sa';
$password   = getenv('DB_PASS') ?: 'Farcosa1.*';

try {
    $pdo = new PDO(
        "sqlsrv:Server={$serverName};Database={$database};TrustServerCertificate=true",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error de conexión a SQL Server.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload) || !isset($payload['registros']) || !is_array($payload['registros'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Payload inválido.']);
    exit;
}

$stmtBuscarUuid = $pdo->prepare(
    'SELECT idNo_general, EstadoRegistro, Cantidad, Nota
       FROM dbo.InventarioConteo
      WHERE ClientUuid = :uuid'
);

$stmtInsertConteo = $pdo->prepare(
    'INSERT INTO dbo.InventarioConteo (
        ClientUuid, idNo_Referencia, Bodega, LocalizacionNombre, Rack,
        Articulo, Lote, Vence, Cantidad, Conteo, Createby, Nota,
        EstadoRegistro, Origen, AlertaSerie, DetalleAlertaSerie,
        SeriesEsperadas, SeriesCapturadas
     )
     OUTPUT INSERTED.idNo_general
     VALUES (
        :uuid, :ref, :bodega, :loc, :rack,
        :articulo, :lote, :vence, :cantidad, :conteo, :usuario, :nota,
        :estado, :origen, :alertaSerie, :detalleAlerta,
        :seriesEsp, :seriesCap
     )'
);

$stmtUpdateConteo = $pdo->prepare(
    'UPDATE dbo.InventarioConteo
        SET Cantidad = :cantidad,
            Lote = :lote,
            Vence = :vence,
            LocalizacionNombre = :loc,
            Rack = :rack,
            Nota = :nota,
            AlertaSerie = :alertaSerie,
            DetalleAlertaSerie = :detalleAlerta,
            SeriesEsperadas = :seriesEsp,
            SeriesCapturadas = :seriesCap
      WHERE idNo_general = :idNoGeneral'
);

$stmtExisteSerie = $pdo->prepare(
    'SELECT 1 FROM dbo.InventarioConteoSerie
      WHERE idNo_general = :idNoGeneral AND SerieNumero = :serie AND EstadoSerie = \'ACTIVO\''
);

$stmtInsertSerie = $pdo->prepare(
    'INSERT INTO dbo.InventarioConteoSerie (
        idNo_general, Articulo, SerieNumero, EstadoSerie, CreadoPor
     )
     VALUES (:idNoGeneral, :articulo, :serie, \'ACTIVO\', :usuario)'
);

$stmtAudit = $pdo->prepare(
    'INSERT INTO dbo.InventarioConteoAudit (
        idNo_general, Accion, Usuario, RolCodigo, Motivo, DatosAnteriores, DatosNuevos
     )
     VALUES (:idNoGeneral, :accion, :usuario, :rolCodigo, :motivo, :antes, :despues)'
);

$stmtAnular = $pdo->prepare(
    'EXEC dbo.sp_AnularInventarioConteo
        @idNo_general    = :idNoGeneral,
        @Usuario         = :usuario,
        @RolCodigo       = :rolCodigo,
        @MotivoAnulacion = :motivo'
);

$insertados = 0;
$actualizados = 0;
$anulados = 0;
$omitidos = 0;
$errores = [];

foreach ($payload['registros'] as $idx => $reg) {
    $uuid = trim((string)($reg['clientUuid'] ?? ''));
    if ($uuid === '') {
        $errores[] = ['index' => $idx, 'error' => 'clientUuid vacío'];
        continue;
    }

    try {
        $pdo->beginTransaction();

        $estadoCliente = strtoupper(trim((string)($reg['estado'] ?? 'ACTIVO')));
        $usuario       = strtoupper(substr(trim((string)($reg['usuario'] ?? 'PWA')), 0, 20));
        $rolCodigo     = strtoupper(substr(trim((string)($reg['rolCodigo'] ?? 'OPERADOR')), 0, 20));
        $bodega        = strtoupper(substr(trim((string)($reg['bodega'] ?? '')), 0, 4));
        $loc           = strtoupper(substr(trim((string)($reg['ubicacion'] ?? '')), 0, 12));
        $rack          = strtoupper(substr(trim((string)($reg['rack'] ?? '')), 0, 15));
        $articulo      = strtoupper(substr(str_replace(' ', '', trim((string)($reg['articulo'] ?? ''))), 0, 20));
        $lote          = strtoupper(substr(trim((string)($reg['lote'] ?? 'ND')), 0, 20));
        $vence         = !empty($reg['vence']) ? (string)$reg['vence'] : null;
        $cantidad      = max(0, (float)($reg['cantidad'] ?? 0));
        $conteo        = (int)($reg['conteo'] ?? 1);
        $reqSerie      = !empty($reg['reqSerie']);
        $seriesEsp     = $reqSerie ? (int)floor($cantidad) : 0;

        $seriesInput = [];
        if (isset($reg['series']) && is_array($reg['series'])) {
            foreach ($reg['series'] as $s) {
                $sv = strtoupper(substr(trim((string)$s), 0, 50));
                if ($sv !== '' && !in_array($sv, $seriesInput, true)) {
                    $seriesInput[] = $sv;
                }
            }
        }
        if ($reqSerie && count($seriesInput) > $seriesEsp) {
            $seriesInput = array_slice($seriesInput, 0, $seriesEsp);
        }

        $nota = trim((string)($reg['nota'] ?? ''));
        $alertaSerie = 0;
        $detalleAlerta = null;
        if ($reqSerie && count($seriesInput) < $seriesEsp) {
            $faltantes = $seriesEsp - count($seriesInput);
            $alertaSerie = 1;
            $detalleAlerta = "Faltan {$faltantes} serie(s) de {$seriesEsp} esperadas.";
            $avisoNota = "[ALERTA SERIE: {$detalleAlerta}]";
            if (!str_contains($nota, $avisoNota)) {
                $nota = trim($nota . ' ' . $avisoNota);
            }
        }
        $nota = substr($nota, 0, 250);

        $stmtBuscarUuid->execute([':uuid' => $uuid]);
        $existente = $stmtBuscarUuid->fetch();

        if ($existente) {
            $idNoGeneral = (int)$existente['idNo_general'];

            if ($estadoCliente === 'ANULADO' && $existente['EstadoRegistro'] === 'ACTIVO') {
                $motivo = trim((string)($reg['motivoAnulacion'] ?? 'Anulado desde PWA'));
                $stmtAnular->execute([
                    ':idNoGeneral' => $idNoGeneral,
                    ':usuario'     => $usuario,
                    ':rolCodigo'   => $rolCodigo,
                    ':motivo'      => $motivo,
                ]);
                $anulados++;
                $pdo->commit();
                continue;
            }

            if ($existente['EstadoRegistro'] === 'ACTIVO' && (($reg['modo'] ?? '') === 'EDITAR' || count($seriesInput) > 0)) {
                $antes = json_encode(['Cantidad' => $existente['Cantidad'], 'Nota' => $existente['Nota']]);
                $stmtUpdateConteo->execute([
                    ':cantidad'      => $cantidad,
                    ':lote'          => $lote !== '' ? $lote : 'ND',
                    ':vence'         => $vence,
                    ':loc'           => $loc,
                    ':rack'          => $rack !== '' ? $rack : null,
                    ':nota'          => $nota !== '' ? $nota : null,
                    ':alertaSerie'   => $alertaSerie,
                    ':detalleAlerta' => $detalleAlerta,
                    ':seriesEsp'     => $seriesEsp,
                    ':seriesCap'     => count($seriesInput),
                    ':idNoGeneral'   => $idNoGeneral,
                ]);

                $seriesActivas = 0;
                foreach ($seriesInput as $sv) {
                    $stmtExisteSerie->execute([':idNoGeneral' => $idNoGeneral, ':serie' => $sv]);
                    if (!$stmtExisteSerie->fetch()) {
                        $stmtInsertSerie->execute([
                            ':idNoGeneral' => $idNoGeneral,
                            ':articulo'    => $articulo,
                            ':serie'       => $sv,
                            ':usuario'     => $usuario,
                        ]);
                    }
                    $seriesActivas++;
                }

                $despues = json_encode(['Cantidad' => $cantidad, 'Nota' => $nota, 'SeriesCapturadas' => $seriesActivas]);
                $stmtAudit->execute([
                    ':idNoGeneral' => $idNoGeneral,
                    ':accion'      => 'EDITAR',
                    ':usuario'     => $usuario,
                    ':rolCodigo'   => $rolCodigo,
                    ':motivo'      => 'Edición / vinculación de series desde PWA',
                    ':antes'       => $antes,
                    ':despues'     => $despues,
                ]);
                $actualizados++;
            } else {
                $omitidos++;
            }

            $pdo->commit();
            continue;
        }

        $stmtInsertConteo->execute([
            ':uuid'          => $uuid,
            ':ref'           => (int)($reg['idNo_Referencia'] ?? 0),
            ':bodega'        => $bodega,
            ':loc'           => $loc,
            ':rack'          => $rack !== '' ? $rack : null,
            ':articulo'      => $articulo,
            ':lote'          => $lote !== '' ? $lote : 'ND',
            ':vence'         => $vence,
            ':cantidad'      => $cantidad,
            ':conteo'        => $conteo,
            ':usuario'       => $usuario,
            ':nota'          => $nota !== '' ? $nota : null,
            ':estado'        => 'ACTIVO',
            ':origen'        => 'PWA',
            ':alertaSerie'   => $alertaSerie,
            ':detalleAlerta' => $detalleAlerta,
            ':seriesEsp'     => $seriesEsp,
            ':seriesCap'     => count($seriesInput),
        ]);
        $idNoGeneral = (int)$stmtInsertConteo->fetchColumn();

        foreach ($seriesInput as $sv) {
            $stmtInsertSerie->execute([
                ':idNoGeneral' => $idNoGeneral,
                ':articulo'    => $articulo,
                ':serie'       => $sv,
                ':usuario'     => $usuario,
            ]);
        }

        if ($estadoCliente === 'ANULADO') {
            $motivo = trim((string)($reg['motivoAnulacion'] ?? 'Anulado localmente antes de sync'));
            $stmtAnular->execute([
                ':idNoGeneral' => $idNoGeneral,
                ':usuario'     => $usuario,
                ':rolCodigo'   => $rolCodigo,
                ':motivo'      => $motivo,
            ]);
            $anulados++;
        } else {
            $insertados++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errores[] = ['clientUuid' => $uuid, 'error' => $e->getMessage()];
    }
}

echo json_encode([
    'ok'           => count($errores) === 0,
    'insertados'   => $insertados,
    'actualizados' => $actualizados,
    'anulados'     => $anulados,
    'omitidos'     => $omitidos,
    'errores'      => $errores,
]);