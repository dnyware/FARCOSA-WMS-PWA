<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Use GET.']);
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

$tipo = $_GET['tipo'] ?? 'plantillas';

try {
    if ($tipo === 'plantillas') {
        $stmt = $pdo->query(
            "SELECT idNo_Referencia, Descripcion, Tipo, Estado, FechaInicio, FechaFinal,
                    UPPER(LTRIM(RTRIM(Division))) AS Division, RequiereSerieTeorica
               FROM dbo.PlantillaReferencia
              WHERE Estado IN ('P', 'A')
              ORDER BY idNo_Referencia DESC"
        );
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($tipo === 'bodegas') {
        $division = strtoupper(trim((string)($_GET['division'] ?? 'CONSUMO')));
        $esFarma  = str_starts_with($division, 'F');

        $sql = $esFarma
            ? "SELECT Bodega, Nombre, TipoBodega
                 FROM dbo.Bodegas
                WHERE Activo = 1
                  AND (UPPER(TipoBodega) = 'MIXTA' OR UPPER(TipoBodega) LIKE 'F%' OR UPPER(Bodega) LIKE 'F%')
                ORDER BY Bodega"
            : "SELECT Bodega, Nombre, TipoBodega
                 FROM dbo.Bodegas
                WHERE Activo = 1
                  AND (UPPER(TipoBodega) = 'MIXTA' OR UPPER(TipoBodega) LIKE 'C%' OR UPPER(Bodega) LIKE 'C%')
                ORDER BY Bodega";

        $stmt = $pdo->query($sql);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($tipo === 'racks') {
        $bodega = strtoupper(substr(trim((string)($_GET['bodega'] ?? '')), 0, 4));
        $stmt = $pdo->prepare(
            "SELECT DISTINCT
                    UPPER(LTRIM(RTRIM(Rack))) AS Rack,
                    UPPER(LTRIM(RTRIM(LocalizacionNombre))) AS LocalizacionNombre
               FROM dbo.Localizaciones
              WHERE Activa = 1
                AND UPPER(LTRIM(RTRIM(Bodega))) = :bodega
              ORDER BY Rack, LocalizacionNombre"
        );
        $stmt->execute([':bodega' => $bodega]);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($tipo === 'articulos') {
        $division = strtoupper(trim((string)($_GET['division'] ?? '')));
        $sql = "SELECT TOP (2000)
                       LTRIM(RTRIM(Articulo)) AS codigo,
                       Descripcion AS descripcion,
                       UM AS um,
                       TipoProducto AS tipo_producto,
                       RequiereLote AS req_lote,
                       RequiereSerie AS req_serie,
                       COALESCE(NULLIF(LTRIM(RTRIM(Division)), ''), 'CONSUMO') AS division,
                       COALESCE(NULLIF(LTRIM(RTRIM(Categoria)), ''), 'SIN_CATEGORIA') AS categoria,
                       COALESCE(NULLIF(LTRIM(RTRIM(Proveedor)), ''), 'SIN_PROVEEDOR') AS proveedor
                  FROM dbo.Articulos
                 WHERE Activo = 1";
        $params = [];
        if ($division !== '') {
            $sql .= " AND (UPPER(LTRIM(RTRIM(Division))) = :div1 OR UPPER(LTRIM(RTRIM(TipoProducto))) = :div2)";
            $params[':div1'] = $division;
            $params[':div2'] = $division;
        }
        $sql .= " ORDER BY Descripcion";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($tipo === 'lotes') {
        $ref      = (int)($_GET['idNo_Referencia'] ?? 0);
        $bodega   = strtoupper(substr(trim((string)($_GET['bodega'] ?? '')), 0, 4));
        $articulo = strtoupper(str_replace(' ', '', trim((string)($_GET['articulo'] ?? ''))));

        $stmt = $pdo->prepare(
            "SELECT LTRIM(RTRIM(Lote)) AS lote,
                    UPPER(LTRIM(RTRIM(LocalizacionNombre))) AS localizacion,
                    Cantidad AS cantidad_teorica,
                    CONVERT(varchar(10), FechaVencimiento, 23) AS fecha_vencimiento
               FROM dbo.Ex_Lote
              WHERE (idNo_Referencia = :ref OR idNo_Referencia IS NULL)
                AND UPPER(LTRIM(RTRIM(Bodega))) = :bodega
                AND UPPER(REPLACE(LTRIM(RTRIM(Articulo)), ' ', '')) = :articulo
              ORDER BY FechaVencimiento ASC, Lote ASC"
        );
        $stmt->execute([
            ':ref'      => $ref,
            ':bodega'   => $bodega,
            ':articulo' => $articulo,
        ]);
        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($tipo === 'registros') {
        $ref = (int)($_GET['idNo_Referencia'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT ic.idNo_general, ic.ClientUuid, ic.idNo_Referencia, ic.Bodega, ic.Rack,
                    ic.LocalizacionNombre, ic.Articulo, ic.Lote,
                    CONVERT(varchar(10), ic.Vence, 23) AS Vence,
                    ic.Cantidad, ic.Conteo, ic.Createby, ic.Nota, ic.EstadoRegistro,
                    ic.AlertaSerie, ic.DetalleAlertaSerie, ic.SeriesEsperadas, ic.SeriesCapturadas,
                    ic.MotivoAnulacion, ic.FechaHora
               FROM dbo.InventarioConteo ic
              WHERE ic.idNo_Referencia = :ref
              ORDER BY ic.idNo_general DESC"
        );
        $stmt->execute([':ref' => $ref]);
        $rows = $stmt->fetchAll();

        $stmtSeries = $pdo->prepare(
            "SELECT idNo_general, SerieNumero
               FROM dbo.InventarioConteoSerie
              WHERE EstadoSerie = 'ACTIVO'
                AND idNo_general IN (
                    SELECT idNo_general FROM dbo.InventarioConteo WHERE idNo_Referencia = :ref
                )"
        );
        $stmtSeries->execute([':ref' => $ref]);
        $seriesPorId = [];
        foreach ($stmtSeries->fetchAll() as $s) {
            $seriesPorId[(int)$s['idNo_general']][] = $s['SerieNumero'];
        }
        foreach ($rows as &$r) {
            $r['series'] = $seriesPorId[(int)$r['idNo_general']] ?? [];
        }

        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Tipo de catálogo no soportado.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}