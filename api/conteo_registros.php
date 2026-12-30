<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = db();

    // 1. Catálogo real de plantillas desde dbo.PlantillaReferencia
    $stmtPlantillas = $pdo->query("
        SELECT TOP (50)
               idNo_Referencia,
               Descripcion,
               Tipo,
               Estado,
               Division,
               RequiereSerieTeorica
        FROM dbo.PlantillaReferencia
        ORDER BY
            CASE WHEN UPPER(COALESCE(Estado, '')) IN ('P', 'A') THEN 0 ELSE 1 END,
            idNo_Referencia DESC
    ");
    $plantillas = $stmtPlantillas ? $stmtPlantillas->fetchAll(PDO::FETCH_ASSOC) : [];

    $plantillaReq = isset($_GET['plantilla']) && $_GET['plantilla'] !== '' ? (int)$_GET['plantilla'] : 0;
    $plantillaId  = $plantillaReq > 0
        ? $plantillaReq
        : (isset($plantillas[0]['idNo_Referencia']) ? (int)$plantillas[0]['idNo_Referencia'] : 0);

    // 2. Catálogo real de bodegas desde dbo.Bodegas
    $bodegas = [];
    try {
        $stmtBod = $pdo->query("
            SELECT DISTINCT
                   UPPER(LTRIM(RTRIM(b.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                   b.Nombre AS BodegaNombre
            FROM dbo.Bodegas AS b
            WHERE b.Activo = 1
            ORDER BY Bodega
        ");
        $bodegas = $stmtBod ? $stmtBod->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $ignored) {
        $bodegas = [];
    }

    $bodega           = strtoupper(trim((string)($_GET['bodega'] ?? '')));
    $rack             = strtoupper(trim((string)($_GET['rack'] ?? '')));
    $ubicacion        = strtoupper(trim((string)($_GET['ubicacion'] ?? '')));
    $articuloFiltro   = strtoupper(trim((string)($_GET['articulo'] ?? '')));
    $usuarioFiltro    = strtoupper(trim((string)($_GET['usuario'] ?? '')));
    $serieFiltro      = strtoupper(trim((string)($_GET['serie'] ?? '')));
    $estadoFiltro     = strtoupper(trim((string)($_GET['estado'] ?? '')));
    $cruce            = strtoupper(trim((string)($_GET['cruce'] ?? 'TODOS')));
    $q                = trim((string)($_GET['q'] ?? ''));
    $includeAnalytics = (string)($_GET['include_analytics'] ?? '0') === '1';

    $metaActual = [
        'idNo_Referencia' => $plantillaId,
        'descripcion'     => 'Sin plantilla seleccionada',
        'division'        => 'CONSUMO',
        'track_series'    => false,
        'track_vence'     => false,
    ];

    foreach ($plantillas as $p) {
        if ((int)$p['idNo_Referencia'] === $plantillaId) {
            $metaActual['descripcion']  = (string)($p['Descripcion'] ?? ('Plantilla #' . $plantillaId));
            $metaActual['division']     = strtoupper((string)($p['Division'] ?? 'CONSUMO'));
            $metaActual['track_series'] = (bool)($p['RequiereSerieTeorica'] ?? false);
            break;
        }
    }

    if ($plantillaId <= 0) {
        echo json_encode([
            'ok'        => true,
            'meta'      => $metaActual,
            'catalogos' => ['plantillas' => $plantillas, 'bodegas' => $bodegas, 'usuarios' => []],
            'kpis'      => [
                'n_Contados' => 0, 'N_Teoricos' => 0, 'pct_Cobertura' => 0,
                'FueraCorte_Arts' => 0, 'TeoricoUnd' => 0, 'FisicoUnd' => 0,
                'DifCostoUSD' => 0, 'DeltaC2_C1' => 0, 'BodegasSinConteo' => 0,
            ],
            'analytics' => ['pareto_usd' => []],
            'rows'      => [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Detección segura de tabla de series (evita error 42S02 si no existe)
    $hasSeriesTable = false;
    try {
        $stObj = $pdo->query("SELECT OBJECT_ID(N'dbo.WMS_Conteo_Serie', N'U') AS obj_id");
        $objId = $stObj ? $stObj->fetchColumn() : null;
        $hasSeriesTable = ($objId !== null && $objId !== false);
    } catch (Throwable $ignored) {
        $hasSeriesTable = false;
    }

    $seriesSelectSql = $hasSeriesTable
        ? "COALESCE(ser.SeriesCount, 0) AS SeriesCount,\n            COALESCE(ser.SeriesTexto, '') AS SeriesTexto"
        : "CAST(0 AS INT) AS SeriesCount,\n            CAST('' AS VARCHAR(MAX)) AS SeriesTexto";

    $seriesJoinSql = $hasSeriesTable
        ? "
        OUTER APPLY (
            SELECT
                COUNT(*) AS SeriesCount,
                STRING_AGG(UPPER(LTRIM(RTRIM(s.Serie))), ',') AS SeriesTexto
            FROM dbo.WMS_Conteo_Serie AS s
            WHERE s.idNo_general = ic.idNo_general
        ) AS ser"
        : '';

    // 4. Registros planos directos desde InventarioConteo + Localizaciones + Articulos + Costo
    $sql = "
        WITH TeoArt AS (
            SELECT
                UPPER(LTRIM(RTRIM(t.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS AS Articulo,
                SUM(COALESCE(t.CantDisponible, 0)) AS TeoricoUnd,
                MAX(COALESCE(t.CostoDol, 0)) AS CostoDolTeorico
            FROM dbo.Teorico AS t
            WHERE t.idNo_Referencia = ?
            GROUP BY
                UPPER(LTRIM(RTRIM(t.Bodega))),
                UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))
        )
        SELECT
            ic.idNo_general AS NoReg,
            CAST(ic.ClientUuid AS VARCHAR(64)) AS clientUuid,
            UPPER(LTRIM(RTRIM(COALESCE(ic.Createby, '')))) COLLATE Modern_Spanish_CI_AS AS Usuario,
            CONVERT(VARCHAR(19), ic.FechaHora, 120) AS FechaHora,
            UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
            UPPER(LTRIM(RTRIM(COALESCE(NULLIF(ic.Rack, ''), NULLIF(loc.Rack, ''), 'SIN_RACK')))) COLLATE Modern_Spanish_CI_AS AS Rack,
            UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, '')))) COLLATE Modern_Spanish_CI_AS AS Ubicacion,
            UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS AS Articulo,
            COALESCE(a.Descripcion, '') AS Descripcion,
            UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND')))) COLLATE Modern_Spanish_CI_AS AS Lote,
            CAST(ic.Conteo AS INT) AS Conteo,
            CASE WHEN ic.Conteo = 1 THEN ic.Cantidad ELSE 0 END AS Conteo1,
            CASE WHEN ic.Conteo = 2 THEN ic.Cantidad ELSE 0 END AS Conteo2,
            CASE WHEN ic.Conteo = 3 THEN ic.Cantidad ELSE 0 END AS Conteo3,
            CASE WHEN ic.EstadoRegistro = 'ACTIVO' THEN ic.Cantidad ELSE 0 END AS Cantidad,
            COALESCE(ta.TeoricoUnd, 0) AS TeoricoUnd,
            CASE WHEN ic.EstadoRegistro = 'ACTIVO' THEN ic.Cantidad ELSE 0 END - COALESCE(ta.TeoricoUnd, 0) AS DifUnd,
            (CASE WHEN ic.EstadoRegistro = 'ACTIVO' THEN ic.Cantidad ELSE 0 END - COALESCE(ta.TeoricoUnd, 0))
                * COALESCE(ac.CostoDolar, ta.CostoDolTeorico, 0) AS DifCostoUSD,
            UPPER(LTRIM(RTRIM(ic.EstadoRegistro))) AS Estado,
            COALESCE(ic.Nota, '') AS Nota,
            COALESCE(ic.MotivoAnulacion, '') AS MotivoAnulacion,
            {$seriesSelectSql}
        FROM dbo.InventarioConteo AS ic
        LEFT JOIN dbo.Localizaciones AS loc
               ON UPPER(LTRIM(RTRIM(loc.Bodega))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS
              AND UPPER(LTRIM(RTRIM(loc.LocalizacionNombre))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(ic.LocalizacionNombre))) COLLATE Modern_Spanish_CI_AS
        LEFT JOIN dbo.Articulos AS a
               ON UPPER(REPLACE(LTRIM(RTRIM(a.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS
        LEFT JOIN TeoArt AS ta
               ON ta.Bodega = UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS
              AND ta.Articulo = UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS
        OUTER APPLY (
            SELECT TOP (1) c.CostoDolar
            FROM dbo.ArticuloCosto AS c
            WHERE UPPER(REPLACE(LTRIM(RTRIM(c.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS
              AND UPPER(LTRIM(RTRIM(c.Bodega))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS
            ORDER BY c.ActualizadoEn DESC, c.CostoId DESC
        ) AS ac
        {$seriesJoinSql}
        WHERE ic.idNo_Referencia = ?
    ";
    $params = [$plantillaId, $plantillaId];

    if ($bodega !== '') {
        $sql .= ' AND UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS = ?';
        $params[] = $bodega;
    }
    if ($rack !== '') {
        $sql .= ' AND UPPER(LTRIM(RTRIM(COALESCE(NULLIF(ic.Rack, \'\'), NULLIF(loc.Rack, \'\'), \'SIN_RACK\')))) COLLATE Modern_Spanish_CI_AS LIKE ?';
        $params[] = '%' . $rack . '%';
    }
    if ($ubicacion !== '') {
        $sql .= ' AND UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, \'\')))) COLLATE Modern_Spanish_CI_AS LIKE ?';
        $params[] = '%' . $ubicacion . '%';
    }
    if ($articuloFiltro !== '') {
        $sql .= ' AND (UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), \' \', \'\')) COLLATE Modern_Spanish_CI_AS LIKE ? OR UPPER(COALESCE(a.Descripcion, \'\')) COLLATE Modern_Spanish_CI_AS LIKE ?)';
        $params[] = '%' . $articuloFiltro . '%';
        $params[] = '%' . $articuloFiltro . '%';
    }
    if ($usuarioFiltro !== '') {
        $sql .= ' AND UPPER(LTRIM(RTRIM(COALESCE(ic.Createby, \'\')))) COLLATE Modern_Spanish_CI_AS LIKE ?';
        $params[] = '%' . $usuarioFiltro . '%';
    }
    if ($hasSeriesTable) {
        if ($serieFiltro === 'CON_SERIE') {
            $sql .= ' AND COALESCE(ser.SeriesCount, 0) > 0';
        } elseif ($serieFiltro === 'SIN_SERIE') {
            $sql .= ' AND COALESCE(ser.SeriesCount, 0) = 0';
        } elseif ($serieFiltro !== '') {
            $sql .= ' AND UPPER(COALESCE(ser.SeriesTexto, \'\')) COLLATE Modern_Spanish_CI_AS LIKE ?';
            $params[] = '%' . $serieFiltro . '%';
        }
    } elseif ($serieFiltro === 'CON_SERIE') {
        $sql .= ' AND 1 = 0';
    }
    if ($estadoFiltro !== '') {
        $sql .= ' AND UPPER(LTRIM(RTRIM(ic.EstadoRegistro))) = ?';
        $params[] = $estadoFiltro;
    }
    if ($cruce === 'NO_EN_TEORICO') {
        $sql .= ' AND ta.Articulo IS NULL AND ic.EstadoRegistro = \'ACTIVO\'';
    } elseif ($cruce === 'DIF') {
        $sql .= ' AND ic.EstadoRegistro = \'ACTIVO\' AND (ic.Cantidad - COALESCE(ta.TeoricoUnd, 0)) <> 0';
    }
    if ($q !== '') {
        if ($hasSeriesTable) {
            $sql .= ' AND (ic.Articulo LIKE ? OR COALESCE(a.Descripcion, \'\') LIKE ? OR COALESCE(ic.Createby, \'\') LIKE ? OR COALESCE(ic.LocalizacionNombre, \'\') LIKE ? OR COALESCE(ser.SeriesTexto, \'\') LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        } else {
            $sql .= ' AND (ic.Articulo LIKE ? OR COALESCE(a.Descripcion, \'\') LIKE ? OR COALESCE(ic.Createby, \'\') LIKE ? OR COALESCE(ic.LocalizacionNombre, \'\') LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
    }

    $sql .= ' ORDER BY ic.FechaHora DESC, ic.idNo_general DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $txt = trim((string)($r['SeriesTexto'] ?? ''));
        $r['series'] = $txt !== '' ? array_values(array_filter(array_map('trim', explode(',', $txt)))) : [];
    }
    unset($r);

    // 5. Catálogo de usuarios presentes en la plantilla + KPIs
    $usuariosSet = [];
    $c1 = 0.0; $c2 = 0.0; $c3 = 0.0; $fisUnd = 0.0; $difUsd = 0.0; $fueraCorte = 0;
    $artsUnicos = [];
    $paretoMap = [];

    foreach ($rows as $r) {
        $usr = strtoupper(trim((string)($r['Usuario'] ?? '')));
        if ($usr !== '') {
            $usuariosSet[$usr] = true;
        }
        if (($r['Estado'] ?? '') !== 'ACTIVO') {
            continue;
        }
        $c1     += (float)($r['Conteo1'] ?? 0);
        $c2     += (float)($r['Conteo2'] ?? 0);
        $c3     += (float)($r['Conteo3'] ?? 0);
        $fisUnd += (float)($r['Cantidad'] ?? 0);
        $difUsd += (float)($r['DifCostoUSD'] ?? 0);

        $artKey = ($r['Bodega'] ?? '') . '|' . ($r['Articulo'] ?? '');
        $artsUnicos[$artKey] = true;
        if ((float)($r['TeoricoUnd'] ?? 0) === 0.0) {
            $fueraCorte++;
        }
        if ($includeAnalytics) {
            $pKey = ($r['Bodega'] ?? '') . '||' . ($r['Articulo'] ?? '');
            $paretoMap[$pKey] = ($paretoMap[$pKey] ?? 0.0) + (float)($r['DifCostoUSD'] ?? 0);
        }
    }
    $usuarios = array_keys($usuariosSet);
    sort($usuarios);

    $teoUnd = 0.0;
    $nTeor = 0;
    try {
        $sqlTeo = "
            SELECT COUNT(DISTINCT UPPER(REPLACE(LTRIM(RTRIM(Articulo)), ' ', ''))) AS n_art,
                   COALESCE(SUM(CantDisponible), 0) AS teo_und
            FROM dbo.Teorico
            WHERE idNo_Referencia = ?
        ";
        $tParams = [$plantillaId];
        if ($bodega !== '') {
            $sqlTeo .= ' AND UPPER(LTRIM(RTRIM(Bodega))) COLLATE Modern_Spanish_CI_AS = ?';
            $tParams[] = $bodega;
        }
        $stTeo = $pdo->prepare($sqlTeo);
        $stTeo->execute($tParams);
        $teoRow = $stTeo->fetch(PDO::FETCH_ASSOC) ?: [];
        $nTeor  = (int)($teoRow['n_art'] ?? 0);
        $teoUnd = (float)($teoRow['teo_und'] ?? 0);
    } catch (Throwable $ignored) {
        $nTeor = 0;
        $teoUnd = 0.0;
    }

    $nCont  = count($artsUnicos);
    $pctCob = $nTeor > 0 ? round(($nCont / $nTeor) * 100, 1) : 0.0;

    $pareto = [];
    if ($includeAnalytics && !empty($paretoMap)) {
        uasort($paretoMap, static fn(float $a, float $b): int => abs($b) <=> abs($a));
        foreach (array_slice($paretoMap, 0, 10, true) as $k => $val) {
            [$bodP, $artP] = explode('||', $k, 2);
            $pareto[] = ['Bodega' => $bodP, 'Articulo' => $artP, 'DifCostoUSD' => $val];
        }
    }

    echo json_encode([
        'ok'        => true,
        'meta'      => $metaActual,
        'catalogos' => ['plantillas' => $plantillas, 'bodegas' => $bodegas, 'usuarios' => $usuarios],
        'kpis'      => [
            'n_Contados'       => $nCont,
            'N_Teoricos'       => $nTeor,
            'pct_Cobertura'    => $pctCob,
            'FueraCorte_Arts'  => $fueraCorte,
            'TeoricoUnd'       => $teoUnd,
            'Conteo1'          => $c1,
            'Conteo2'          => $c2,
            'Conteo3'          => $c3,
            'FisicoUnd'        => $fisUnd,
            'DifCostoUSD'      => $difUsd,
            'DeltaC2_C1'       => $c2 - $c1,
            'BodegasSinConteo' => 0,
        ],
        'analytics' => ['pareto_usd' => $pareto],
        'rows'      => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al consultar registros de conteo: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}