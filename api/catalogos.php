<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'error' => 'Método no permitido. Use GET.']));
}

require_once __DIR__ . '/../src/Config/db.php';

function jsonOut(int $code, array $payload): never {
    http_response_code($code);
    exit(json_encode($payload));
}

function fetchSeriesPorRef(PDO $pdo, int $ref): array {
    $stmt = $pdo->prepare(
        "SELECT s.idNo_general, s.SerieNumero
           FROM dbo.InventarioConteoSerie s
           JOIN dbo.InventarioConteo ic ON ic.idNo_general = s.idNo_general
          WHERE s.EstadoSerie = 'ACTIVO' AND ic.idNo_Referencia = :ref"
    );
    $stmt->execute([':ref' => $ref]);
    $out = [];
    foreach ($stmt->fetchAll() as $s) {
        $out[(int)$s['idNo_general']][] = $s['SerieNumero'];
    }
    return $out;
}

try {
    $pdo  = db();
    $tipo = $_GET['tipo'] ?? 'plantillas';

    $data = match ($tipo) {
        'plantillas' => $pdo->query(
            "SELECT idNo_Referencia, Descripcion, Tipo, Estado, FechaInicio, FechaFinal, RequiereSerieTeorica,
                    CASE
                        WHEN UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) LIKE 'F%' OR UPPER(LTRIM(RTRIM(COALESCE(Tipo, '')))) = 'F' THEN 'FARMACO'
                        WHEN UPPER(LTRIM(RTRIM(COALESCE(Division, '')))) LIKE 'C%' OR UPPER(LTRIM(RTRIM(COALESCE(Tipo, '')))) = 'C' THEN 'CONSUMO'
                        ELSE COALESCE(NULLIF(UPPER(LTRIM(RTRIM(Division))), ''), 'CONSUMO')
                    END AS Division
               FROM dbo.PlantillaReferencia
              WHERE Estado IN ('P', 'A')
              ORDER BY idNo_Referencia DESC"
        )->fetchAll(),

        'bodegas' => (function () use ($pdo) {
            $pref = str_starts_with(strtoupper(trim((string)($_GET['division'] ?? 'CONSUMO'))), 'F') ? 'F%' : 'C%';
            $stmt = $pdo->prepare(
                "SELECT Bodega, Nombre, TipoBodega FROM dbo.Bodegas
                  WHERE Activo = 1 AND (UPPER(TipoBodega) = 'MIXTA' OR UPPER(TipoBodega) LIKE :p OR UPPER(Bodega) LIKE :b)
                  ORDER BY Bodega"
            );
            $stmt->execute([':p' => $pref, ':b' => $pref]);
            return $stmt->fetchAll();
        })(),

        'racks' => (function () use ($pdo) {
            $stmt = $pdo->prepare(
                "SELECT DISTINCT UPPER(LTRIM(RTRIM(Rack))) AS Rack, UPPER(LTRIM(RTRIM(LocalizacionNombre))) AS LocalizacionNombre
                   FROM dbo.Localizaciones
                  WHERE Activa = 1 AND UPPER(LTRIM(RTRIM(Bodega))) = :bodega
                  ORDER BY Rack, LocalizacionNombre"
            );
            $stmt->execute([':bodega' => strtoupper(substr(trim((string)($_GET['bodega'] ?? '')), 0, 4))]);
            return $stmt->fetchAll();
        })(),

        'articulos' => (function () use ($pdo) {
            $div = strtoupper(trim((string)($_GET['division'] ?? '')));
            $sql = "SELECT TOP (2000) LTRIM(RTRIM(Articulo)) AS codigo, Descripcion AS descripcion, UM AS um,
                           TipoProducto AS tipo_producto, RequiereLote AS req_lote, RequiereSerie AS req_serie,
                           COALESCE(NULLIF(LTRIM(RTRIM(Division)), ''), 'CONSUMO') AS division,
                           COALESCE(NULLIF(LTRIM(RTRIM(Categoria)), ''), 'SIN_CATEGORIA') AS categoria,
                           COALESCE(NULLIF(LTRIM(RTRIM(Proveedor)), ''), 'SIN_PROVEEDOR') AS proveedor
                      FROM dbo.Articulos WHERE Activo = 1";
            $params = [];
            if ($div !== '') {
                $sql .= " AND (UPPER(LTRIM(RTRIM(Division))) = :d1 OR UPPER(LTRIM(RTRIM(TipoProducto))) = :d2)";
                $params = [':d1' => $div, ':d2' => $div];
            }
            $stmt = $pdo->prepare($sql . " ORDER BY Descripcion");
            $stmt->execute($params);
            return $stmt->fetchAll();
        })(),

        'lotes' => (function () use ($pdo) {
            $ref  = (int)($_GET['idNo_Referencia'] ?? 0);
            $bod  = strtoupper(substr(trim((string)($_GET['bodega'] ?? '')), 0, 4));
            $loc  = strtoupper(trim((string)($_GET['ubicacion'] ?? '')));
            $art  = strtoupper(str_replace(' ', '', trim((string)($_GET['articulo'] ?? ''))));
            $stmt = $pdo->prepare(
                "SELECT UPPER(LTRIM(RTRIM(Bodega))) AS bodega, LTRIM(RTRIM(Lote)) AS lote,
                        UPPER(LTRIM(RTRIM(LocalizacionNombre))) AS localizacion, Cantidad AS cantidad_teorica,
                        CONVERT(varchar(10), FechaVencimiento, 23) AS fecha_vencimiento
                   FROM dbo.Ex_Lote
                  WHERE (idNo_Referencia = :ref OR idNo_Referencia IS NULL)
                    AND UPPER(REPLACE(LTRIM(RTRIM(Articulo)), ' ', '')) = :art
                  ORDER BY CASE WHEN :b1 <> '' AND UPPER(LTRIM(RTRIM(Bodega))) = :b2 THEN 0 ELSE 1 END,
                           CASE WHEN :l1 <> '' AND UPPER(LTRIM(RTRIM(LocalizacionNombre))) = :l2 THEN 0 ELSE 1 END,
                           FechaVencimiento ASC, Lote ASC"
            );
            $stmt->execute([':ref' => $ref, ':art' => $art, ':b1' => $bod, ':b2' => $bod, ':l1' => $loc, ':l2' => $loc]);
            return $stmt->fetchAll();
        })(),

        'registros' => (function () use ($pdo) {
            $ref  = (int)($_GET['idNo_Referencia'] ?? 0);
            $stmt = $pdo->prepare(
                "SELECT idNo_general, ClientUuid, idNo_Referencia, Bodega, Rack, LocalizacionNombre, Articulo, Lote,
                        CONVERT(varchar(10), Vence, 23) AS Vence, Cantidad, Conteo, Createby, Nota, EstadoRegistro,
                        AlertaSerie, DetalleAlertaSerie, SeriesEsperadas, SeriesCapturadas, MotivoAnulacion, FechaHora
                   FROM dbo.InventarioConteo WHERE idNo_Referencia = :ref ORDER BY idNo_general DESC"
            );
            $stmt->execute([':ref' => $ref]);
            $rows   = $stmt->fetchAll();
            $series = fetchSeriesPorRef($pdo, $ref);
            foreach ($rows as &$r) {
                $r['series'] = $series[(int)$r['idNo_general']] ?? [];
            }
            return $rows;
        })(),

        default => jsonOut(400, ['ok' => false, 'error' => 'Tipo de catálogo no soportado.']),
    };

    jsonOut(200, ['ok' => true, 'data' => $data]);
} catch (Throwable $e) {
    jsonOut(500, ['ok' => false, 'error' => $e->getMessage()]);
}