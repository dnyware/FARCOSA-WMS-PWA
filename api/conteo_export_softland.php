<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
api_require_method('GET');

$pdo = db();

$plantilla = max(1, (int)($_GET['plantilla'] ?? 6));
$bodega    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$soloDif   = ((string)($_GET['solo_dif'] ?? '0')) === '1';

if ($bodega === '') {
    api_json(400, ['ok' => false, 'error' => 'Debe indicar una bodega (ej. C01, C18, C17).']);
}

try {
    $stmt = $pdo->prepare("
        WITH Teo AS (
            SELECT
                UPPER(LTRIM(RTRIM(ARTICULO)))   AS Articulo,
                MAX(DESCRIPCION)                AS Descripcion,
                SUM(ISNULL(CANT_DISPONIBLE, 0)) AS TeoricoUnd,
                MAX(ISNULL(COSTO_DOL, 0))        AS CostoDol
            FROM dbo.WMS_Teorico_Snapshot
            WHERE UPPER(LTRIM(RTRIM(BODEGA))) = :bodega
            GROUP BY UPPER(LTRIM(RTRIM(ARTICULO)))
        ),
        Con AS (
            SELECT
                Articulo,
                SUM(Conteo1)                AS Conteo1,
                SUM(Conteo2)                AS Conteo2,
                SUM(Conteo3)                AS Conteo3,
                SUM(FisicoConsolidado)      AS FisicoUnd,
                STRING_AGG(Ubicacion, ', ') AS Ubicaciones
            FROM dbo.vw_wms_conteo_consolidado
            WHERE No_Plantilla = :plantilla AND Bodega = :bodega
            GROUP BY Articulo
        )
        SELECT
            :plantilla AS NO_PLANTILLA,
            :bodega    AS BODEGA,
            COALESCE(c.Articulo, t.Articulo) AS ARTICULO,
            ISNULL(t.Descripcion, '')        AS DESCRIPCION,
            'DC'                             AS LOTE,
            ISNULL(c.Ubicaciones, '')        AS UBICACIONES,
            ISNULL(t.TeoricoUnd, 0)          AS TEORICO,
            ISNULL(c.Conteo1, 0)             AS CONTEO1,
            ISNULL(c.Conteo2, 0)             AS CONTEO2,
            ISNULL(c.Conteo3, 0)             AS CONTEO3,
            ISNULL(c.FisicoUnd, 0)           AS FISICO_CONSOLIDADO,
            ISNULL(c.FisicoUnd, 0) - ISNULL(t.TeoricoUnd, 0) AS DIF_UND,
            ISNULL(t.CostoDol, 0)            AS COSTO_DOLAR,
            (ISNULL(c.FisicoUnd, 0) - ISNULL(t.TeoricoUnd, 0)) * ISNULL(t.CostoDol, 0) AS DIF_COSTO,
            CASE
                WHEN t.Articulo IS NULL THEN 'NO_EN_TEORICO'
                WHEN c.Articulo IS NULL THEN 'NO_CONTADO'
                WHEN ISNULL(c.FisicoUnd, 0) > ISNULL(t.TeoricoUnd, 0) THEN 'SOBRANTE'
                WHEN ISNULL(c.FisicoUnd, 0) < ISNULL(t.TeoricoUnd, 0) THEN 'FALTANTE'
                ELSE 'CUADRADO'
            END AS CLASIFICACION,
            '' AS FOLIO_SOFTLAND
        FROM Teo t
        FULL OUTER JOIN Con c ON c.Articulo = t.Articulo
        " . ($soloDif ? "WHERE ISNULL(c.FisicoUnd, 0) <> ISNULL(t.TeoricoUnd, 0)" : "") . "
        ORDER BY ARTICULO
    ");
    $stmt->execute([':plantilla' => $plantilla, ':bodega' => $bodega]);

    $filename = sprintf('softland_boleta_p%d_%s_%s.csv', $plantilla, $bodega, date('Ymd_His'));
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'NO_PLANTILLA', 'BODEGA', 'ARTICULO', 'DESCRIPCION', 'LOTE', 'UBICACIONES',
        'TEORICO', 'CONTEO1', 'CONTEO2', 'CONTEO3', 'FISICO_CONSOLIDADO',
        'DIF_UND', 'COSTO_DOLAR', 'DIF_COSTO', 'CLASIFICACION', 'FOLIO_SOFTLAND'
    ]);

    while ($row = $stmt->fetch()) {
        fputcsv($out, [
            $row['NO_PLANTILLA'], $row['BODEGA'], $row['ARTICULO'], $row['DESCRIPCION'],
            $row['LOTE'], $row['UBICACIONES'], $row['TEORICO'], $row['CONTEO1'],
            $row['CONTEO2'], $row['CONTEO3'], $row['FISICO_CONSOLIDADO'], $row['DIF_UND'],
            $row['COSTO_DOLAR'], $row['DIF_COSTO'], $row['CLASIFICACION'], $row['FOLIO_SOFTLAND']
        ]);
    }
    fclose($out);
    exit;
} catch (Throwable $e) {
    api_json(500, ['ok' => false, 'error' => 'Error al exportar el layout de Softland.']);
}