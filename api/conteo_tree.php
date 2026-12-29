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

    // 2. Catálogo real de bodegas desde dbo.Bodegas + cobertura
    $bodegas = [];
    try {
        $stmtBod = $pdo->query("
            SELECT DISTINCT
                   UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                   b.Nombre AS BodegaNombre
            FROM dbo.vw_wms_cobertura_rack_real AS v
            LEFT JOIN dbo.Bodegas AS b
                   ON UPPER(LTRIM(RTRIM(b.Bodega))) COLLATE Modern_Spanish_CI_AS
                    = UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS
            WHERE v.Bodega IS NOT NULL AND LTRIM(RTRIM(v.Bodega)) <> ''
            ORDER BY Bodega
        ");
        $bodegas = $stmtBod ? $stmtBod->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $ignored) {
        $bodegas = [];
    }

    $bodega           = strtoupper(trim((string)($_GET['bodega'] ?? '')));
    $rack             = strtoupper(trim((string)($_GET['rack'] ?? '')));
    $ubicacion        = strtoupper(trim((string)($_GET['ubicacion'] ?? '')));
    $cruce            = strtoupper(trim((string)($_GET['cruce'] ?? 'TODOS')));
    $q                = trim((string)($_GET['q'] ?? ''));
    $level            = strtolower(trim((string)($_GET['level'] ?? 'bodega')));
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
            'catalogos' => ['plantillas' => $plantillas, 'bodegas' => $bodegas],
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

    // 3. Nivel 3: Artículos agrupados por Bodega + Rack + Ubicacion + Articulo + Lote
    if ($level === 'articulo') {
        $sqlArt = "
            WITH TeoArt AS (
                SELECT
                    t.idNo_Referencia,
                    UPPER(LTRIM(RTRIM(t.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                    UPPER(LTRIM(RTRIM(COALESCE(l.Rack, t.Localizacion, 'SIN_RACK')))) COLLATE Modern_Spanish_CI_AS AS Rack,
                    UPPER(LTRIM(RTRIM(COALESCE(t.Localizacion, 'SIN_UBIC')))) COLLATE Modern_Spanish_CI_AS AS Ubicacion,
                    UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS AS Articulo,
                    UPPER(LTRIM(RTRIM(COALESCE(t.Lote, 'ND')))) COLLATE Modern_Spanish_CI_AS AS Lote,
                    MAX(COALESCE(a.Descripcion, t.Descripcion)) AS NArticulo,
                    SUM(COALESCE(t.CantDisponible, 0)) AS TeoricoUnd,
                    MAX(COALESCE(t.CostoDol, 0)) AS CostoDolTeorico
                FROM dbo.Teorico AS t
                LEFT JOIN dbo.Localizaciones AS l
                       ON UPPER(LTRIM(RTRIM(l.Bodega))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(t.Bodega))) COLLATE Modern_Spanish_CI_AS
                      AND UPPER(LTRIM(RTRIM(l.LocalizacionNombre))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(COALESCE(t.Localizacion, '')))) COLLATE Modern_Spanish_CI_AS
                LEFT JOIN dbo.Articulos AS a
                       ON UPPER(REPLACE(LTRIM(RTRIM(a.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS
                WHERE t.idNo_Referencia = ?
                GROUP BY
                    t.idNo_Referencia,
                    UPPER(LTRIM(RTRIM(t.Bodega))),
                    UPPER(LTRIM(RTRIM(COALESCE(l.Rack, t.Localizacion, 'SIN_RACK')))),
                    UPPER(LTRIM(RTRIM(COALESCE(t.Localizacion, 'SIN_UBIC')))),
                    UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', '')),
                    UPPER(LTRIM(RTRIM(COALESCE(t.Lote, 'ND'))))
            ),
            FisArt AS (
                SELECT
                    r.idNo_Referencia,
                    r.Bodega COLLATE Modern_Spanish_CI_AS AS Bodega,
                    UPPER(LTRIM(RTRIM(COALESCE(ic_rack.Rack, l.Rack, 'SIN_RACK')))) COLLATE Modern_Spanish_CI_AS AS Rack,
                    COALESCE(NULLIF(r.LocalizacionNombre, ''), 'SIN_UBIC') COLLATE Modern_Spanish_CI_AS AS Ubicacion,
                    r.Articulo COLLATE Modern_Spanish_CI_AS AS Articulo,
                    r.Lote COLLATE Modern_Spanish_CI_AS AS Lote,
                    MAX(a.Descripcion) AS NArticulo,
                    SUM(COALESCE(r.Conteo1, 0)) AS Conteo1,
                    SUM(COALESCE(r.Conteo2, 0)) AS Conteo2,
                    SUM(COALESCE(r.Conteo3, 0)) AS Conteo3,
                    SUM(COALESCE(r.FisicoValido, 0)) AS FisicoUnd
                FROM dbo.vw_wms_conteo_activo_resumen AS r
                LEFT JOIN dbo.Localizaciones AS l
                       ON UPPER(LTRIM(RTRIM(l.Bodega))) COLLATE Modern_Spanish_CI_AS = r.Bodega COLLATE Modern_Spanish_CI_AS
                      AND UPPER(LTRIM(RTRIM(l.LocalizacionNombre))) COLLATE Modern_Spanish_CI_AS = r.LocalizacionNombre COLLATE Modern_Spanish_CI_AS
                LEFT JOIN dbo.Articulos AS a
                       ON UPPER(REPLACE(LTRIM(RTRIM(a.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = r.Articulo COLLATE Modern_Spanish_CI_AS
                OUTER APPLY (
                    SELECT TOP (1) NULLIF(LTRIM(RTRIM(ic.Rack)), '') AS Rack
                    FROM dbo.InventarioConteo AS ic
                    WHERE ic.idNo_Referencia = r.idNo_Referencia
                      AND ic.EstadoRegistro = 'ACTIVO'
                      AND UPPER(LTRIM(RTRIM(ic.Bodega))) COLLATE Modern_Spanish_CI_AS = r.Bodega COLLATE Modern_Spanish_CI_AS
                      AND UPPER(REPLACE(LTRIM(RTRIM(ic.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = r.Articulo COLLATE Modern_Spanish_CI_AS
                      AND UPPER(LTRIM(RTRIM(COALESCE(ic.LocalizacionNombre, '')))) COLLATE Modern_Spanish_CI_AS = r.LocalizacionNombre COLLATE Modern_Spanish_CI_AS
                      AND UPPER(LTRIM(RTRIM(COALESCE(ic.Lote, 'ND')))) COLLATE Modern_Spanish_CI_AS = r.Lote COLLATE Modern_Spanish_CI_AS
                    ORDER BY ic.FechaHora DESC, ic.idNo_general DESC
                ) AS ic_rack
                WHERE r.idNo_Referencia = ?
                GROUP BY
                    r.idNo_Referencia,
                    r.Bodega,
                    UPPER(LTRIM(RTRIM(COALESCE(ic_rack.Rack, l.Rack, 'SIN_RACK')))),
                    COALESCE(NULLIF(r.LocalizacionNombre, ''), 'SIN_UBIC'),
                    r.Articulo,
                    r.Lote
            ),
            BaseArt AS (
                SELECT
                    COALESCE(ta.idNo_Referencia, fa.idNo_Referencia) AS idNo_Referencia,
                    COALESCE(ta.Bodega, fa.Bodega) AS Bodega,
                    COALESCE(ta.Rack, fa.Rack, 'SIN_RACK') AS Rack,
                    COALESCE(ta.Ubicacion, fa.Ubicacion, 'SIN_UBIC') AS Ubicacion,
                    COALESCE(ta.Articulo, fa.Articulo) AS Articulo,
                    COALESCE(ta.NArticulo, fa.NArticulo, COALESCE(ta.Articulo, fa.Articulo)) AS NArticulo,
                    COALESCE(ta.Lote, fa.Lote, 'ND') AS Lote,
                    COALESCE(ta.TeoricoUnd, 0) AS TeoricoUnd,
                    COALESCE(fa.Conteo1, 0) AS Conteo1,
                    COALESCE(fa.Conteo2, 0) AS Conteo2,
                    COALESCE(fa.Conteo3, 0) AS Conteo3,
                    COALESCE(fa.FisicoUnd, 0) AS FisicoUnd,
                    COALESCE(fa.FisicoUnd, 0) - COALESCE(ta.TeoricoUnd, 0) AS DifUnd,
                    (COALESCE(fa.FisicoUnd, 0) - COALESCE(ta.TeoricoUnd, 0)) * COALESCE(ac.CostoDolar, ta.CostoDolTeorico, 0) AS DifCostoUSD,
                    COALESCE(fa.Conteo2, 0) - COALESCE(fa.Conteo1, 0) AS DeltaC2_C1
                FROM TeoArt AS ta
                FULL OUTER JOIN FisArt AS fa
                       ON fa.idNo_Referencia = ta.idNo_Referencia
                      AND fa.Bodega = ta.Bodega
                      AND fa.Rack = ta.Rack
                      AND fa.Ubicacion = ta.Ubicacion
                      AND fa.Articulo = ta.Articulo
                      AND fa.Lote = ta.Lote
                OUTER APPLY (
                    SELECT TOP (1) c.CostoDolar
                    FROM dbo.ArticuloCosto AS c
                    WHERE UPPER(REPLACE(LTRIM(RTRIM(c.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = COALESCE(ta.Articulo, fa.Articulo)
                      AND UPPER(LTRIM(RTRIM(c.Bodega))) COLLATE Modern_Spanish_CI_AS = COALESCE(ta.Bodega, fa.Bodega)
                    ORDER BY c.ActualizadoEn DESC, c.CostoId DESC
                ) AS ac
            )
            SELECT
                Bodega,
                Rack,
                Ubicacion,
                Articulo,
                MAX(NArticulo) AS NArticulo,
                Lote,
                SUM(TeoricoUnd) AS TeoricoUnd,
                SUM(Conteo1) AS Conteo1,
                SUM(Conteo2) AS Conteo2,
                SUM(Conteo3) AS Conteo3,
                SUM(FisicoUnd) AS FisicoUnd,
                SUM(DifUnd) AS DifUnd,
                SUM(DifCostoUSD) AS DifCostoUSD,
                SUM(DeltaC2_C1) AS DeltaC2_C1
            FROM BaseArt
            WHERE idNo_Referencia = ?
        ";
        $artParams = [$plantillaId, $plantillaId, $plantillaId];

        if ($bodega !== '') {
            $sqlArt .= ' AND Bodega = ?';
            $artParams[] = $bodega;
        }
        if ($rack !== '') {
            $sqlArt .= ' AND Rack = ?';
            $artParams[] = $rack;
        }
        if ($ubicacion !== '') {
            $sqlArt .= ' AND Ubicacion = ?';
            $artParams[] = $ubicacion;
        }
        if ($cruce === 'NO_CONTADO') {
            $sqlArt .= ' AND TeoricoUnd > 0 AND FisicoUnd = 0';
        } elseif ($cruce === 'NO_EN_TEORICO') {
            $sqlArt .= ' AND TeoricoUnd = 0 AND FisicoUnd > 0';
        } elseif ($cruce === 'DIF') {
            $sqlArt .= ' AND DifUnd <> 0';
        } elseif ($cruce === 'DIF_RONDAS') {
            $sqlArt .= ' AND DeltaC2_C1 <> 0';
        }
        if ($q !== '') {
            $sqlArt .= ' AND (Articulo LIKE ? OR NArticulo LIKE ? OR Ubicacion LIKE ? OR Lote LIKE ?)';
            $like = '%' . $q . '%';
            array_push($artParams, $like, $like, $like, $like);
        }

        $sqlArt .= ' GROUP BY Bodega, Rack, Ubicacion, Articulo, Lote ORDER BY Rack, Ubicacion, Articulo, Lote';

        $stmtArt = $pdo->prepare($sqlArt);
        $stmtArt->execute($artParams);
        $rows = $stmtArt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'ok'        => true,
            'meta'      => $metaActual,
            'catalogos' => ['plantillas' => $plantillas, 'bodegas' => $bodegas],
            'rows'      => $rows,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. Filtro común para bodega / rack en vw_wms_cobertura_rack_real
    $where = ['v.idNo_Referencia = ?'];
    $params = [$plantillaId];

    if ($bodega !== '') {
        $where[] = 'UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS = ?';
        $params[] = $bodega;
    }
    if ($rack !== '') {
        $where[] = 'UPPER(COALESCE(v.Rack, \'\')) COLLATE Modern_Spanish_CI_AS LIKE ?';
        $params[] = '%' . $rack . '%';
    }
    if ($cruce === 'NO_CONTADO') {
        $where[] = 'COALESCE(v.N_Teoricos, 0) > 0 AND COALESCE(v.FisicoUnd, 0) = 0';
    } elseif ($cruce === 'NO_EN_TEORICO') {
        $where[] = 'COALESCE(v.FueraCorte_Arts, 0) > 0';
    } elseif ($cruce === 'DIF') {
        $where[] = 'COALESCE(v.DifUnd, 0) <> 0';
    } elseif ($cruce === 'DIF_RONDAS') {
        $where[] = 'COALESCE(v.DeltaC2_C1, 0) <> 0';
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    if ($level === 'rack') {
        $sqlRows = "
            SELECT
                UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                COALESCE(NULLIF(LTRIM(RTRIM(v.Rack)), ''), 'SIN_RACK') COLLATE Modern_Spanish_CI_AS AS Rack,
                SUM(COALESCE(v.N_Teoricos, 0)) AS N_Teoricos,
                SUM(COALESCE(v.n_Contados, 0)) AS n_Contados,
                SUM(COALESCE(v.FueraCorte_Arts, 0)) AS FueraCorte_Arts,
                SUM(COALESCE(v.TeoricoUnd, 0)) AS TeoricoUnd,
                SUM(COALESCE(v.Conteo1, 0)) AS Conteo1,
                SUM(COALESCE(v.Conteo2, 0)) AS Conteo2,
                SUM(COALESCE(v.Conteo3, 0)) AS Conteo3,
                SUM(COALESCE(v.FisicoUnd, 0)) AS FisicoUnd,
                SUM(COALESCE(v.DifUnd, 0)) AS DifUnd,
                SUM(COALESCE(v.DifCostoUSD, 0)) AS DifCostoUSD,
                SUM(COALESCE(v.DeltaC2_C1, 0)) AS DeltaC2_C1
            FROM dbo.vw_wms_cobertura_rack_real AS v
            {$whereSql}
            GROUP BY UPPER(LTRIM(RTRIM(v.Bodega))), COALESCE(NULLIF(LTRIM(RTRIM(v.Rack)), ''), 'SIN_RACK')
            ORDER BY Rack
        ";
    } else {
        $sqlRows = "
            SELECT
                UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                MAX(b.Nombre) AS BodegaNombre,
                SUM(COALESCE(v.N_Teoricos, 0)) AS N_Teoricos,
                SUM(COALESCE(v.n_Contados, 0)) AS n_Contados,
                SUM(COALESCE(v.FueraCorte_Arts, 0)) AS FueraCorte_Arts,
                SUM(COALESCE(v.TeoricoUnd, 0)) AS TeoricoUnd,
                SUM(COALESCE(v.Conteo1, 0)) AS Conteo1,
                SUM(COALESCE(v.Conteo2, 0)) AS Conteo2,
                SUM(COALESCE(v.Conteo3, 0)) AS Conteo3,
                SUM(COALESCE(v.FisicoUnd, 0)) AS FisicoUnd,
                SUM(COALESCE(v.DifUnd, 0)) AS DifUnd,
                SUM(COALESCE(v.DifCostoUSD, 0)) AS DifCostoUSD,
                SUM(COALESCE(v.DeltaC2_C1, 0)) AS DeltaC2_C1
            FROM dbo.vw_wms_cobertura_rack_real AS v
            LEFT JOIN dbo.Bodegas AS b
                   ON UPPER(LTRIM(RTRIM(b.Bodega))) COLLATE Modern_Spanish_CI_AS = UPPER(LTRIM(RTRIM(v.Bodega))) COLLATE Modern_Spanish_CI_AS
            {$whereSql}
            GROUP BY UPPER(LTRIM(RTRIM(v.Bodega)))
            ORDER BY Bodega
        ";
    }

    $stmtRows = $pdo->prepare($sqlRows);
    $stmtRows->execute($params);
    $rows = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

    // 5. KPIs agregados
    $nTeor = 0; $nCont = 0; $fueraCorte = 0;
    $teoUnd = 0.0; $c1 = 0.0; $c2 = 0.0; $c3 = 0.0; $fisUnd = 0.0;
    $difUnd = 0.0; $difUsd = 0.0; $deltaC2C1 = 0.0; $bodSinConteo = 0;

    foreach ($rows as $r) {
        $nt = (int)($r['N_Teoricos'] ?? 0);
        $nc = (int)($r['n_Contados'] ?? 0);
        $nTeor += $nt;
        $nCont += $nc;
        if ($nt > 0 && $nc === 0) {
            $bodSinConteo++;
        }
        $fueraCorte += (int)($r['FueraCorte_Arts'] ?? 0);
        $teoUnd     += (float)($r['TeoricoUnd'] ?? 0);
        $c1         += (float)($r['Conteo1'] ?? 0);
        $c2         += (float)($r['Conteo2'] ?? 0);
        $c3         += (float)($r['Conteo3'] ?? 0);
        $fisUnd     += (float)($r['FisicoUnd'] ?? 0);
        $difUnd     += (float)($r['DifUnd'] ?? 0);
        $difUsd     += (float)($r['DifCostoUSD'] ?? 0);
        $deltaC2C1  += (float)($r['DeltaC2_C1'] ?? 0);
    }

    $pctCob = $nTeor > 0 ? round(($nCont / $nTeor) * 100, 1) : 0.0;

    $analytics = ['pareto_usd' => []];
    if ($includeAnalytics) {
        $sqlPareto = "
            WITH TeoP AS (
                SELECT
                    t.idNo_Referencia,
                    UPPER(LTRIM(RTRIM(t.Bodega))) COLLATE Modern_Spanish_CI_AS AS Bodega,
                    UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS AS Articulo,
                    SUM(COALESCE(t.CantDisponible, 0)) AS TeoricoUnd,
                    MAX(COALESCE(t.CostoDol, 0)) AS CostoDolTeorico
                FROM dbo.Teorico AS t
                WHERE t.idNo_Referencia = ?
                GROUP BY t.idNo_Referencia, UPPER(LTRIM(RTRIM(t.Bodega))), UPPER(REPLACE(LTRIM(RTRIM(t.Articulo)), ' ', ''))
            ),
            FisP AS (
                SELECT
                    r.idNo_Referencia,
                    r.Bodega COLLATE Modern_Spanish_CI_AS AS Bodega,
                    r.Articulo COLLATE Modern_Spanish_CI_AS AS Articulo,
                    SUM(COALESCE(r.FisicoValido, 0)) AS FisicoUnd
                FROM dbo.vw_wms_conteo_activo_resumen AS r
                WHERE r.idNo_Referencia = ?
                GROUP BY r.idNo_Referencia, r.Bodega, r.Articulo
            )
            SELECT TOP (10)
                COALESCE(tp.Bodega, fp.Bodega) AS Bodega,
                COALESCE(tp.Articulo, fp.Articulo) AS Articulo,
                SUM((COALESCE(fp.FisicoUnd, 0) - COALESCE(tp.TeoricoUnd, 0)) * COALESCE(ac.CostoDolar, tp.CostoDolTeorico, 0)) AS DifCostoUSD
            FROM TeoP AS tp
            FULL OUTER JOIN FisP AS fp
                   ON fp.idNo_Referencia = tp.idNo_Referencia
                  AND fp.Bodega = tp.Bodega
                  AND fp.Articulo = tp.Articulo
            OUTER APPLY (
                SELECT TOP (1) c.CostoDolar
                FROM dbo.ArticuloCosto AS c
                WHERE UPPER(REPLACE(LTRIM(RTRIM(c.Articulo)), ' ', '')) COLLATE Modern_Spanish_CI_AS = COALESCE(tp.Articulo, fp.Articulo)
                  AND UPPER(LTRIM(RTRIM(c.Bodega))) COLLATE Modern_Spanish_CI_AS = COALESCE(tp.Bodega, fp.Bodega)
                ORDER BY c.ActualizadoEn DESC, c.CostoId DESC
            ) AS ac
            WHERE COALESCE(tp.idNo_Referencia, fp.idNo_Referencia) = ?
        ";
        $pParams = [$plantillaId, $plantillaId, $plantillaId];
        if ($bodega !== '') {
            $sqlPareto .= ' AND COALESCE(tp.Bodega, fp.Bodega) = ?';
            $pParams[] = $bodega;
        }
        $sqlPareto .= ' GROUP BY COALESCE(tp.Bodega, fp.Bodega), COALESCE(tp.Articulo, fp.Articulo) ORDER BY ABS(SUM((COALESCE(fp.FisicoUnd, 0) - COALESCE(tp.TeoricoUnd, 0)) * COALESCE(ac.CostoDolar, tp.CostoDolTeorico, 0))) DESC';

        $stmtP = $pdo->prepare($sqlPareto);
        $stmtP->execute($pParams);
        $analytics['pareto_usd'] = $stmtP->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode([
        'ok'        => true,
        'meta'      => $metaActual,
        'catalogos' => ['plantillas' => $plantillas, 'bodegas' => $bodegas],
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
            'DifUnd'           => $difUnd,
            'DifCostoUSD'      => $difUsd,
            'DeltaC2_C1'       => $deltaC2C1,
            'BodegasSinConteo' => $bodSinConteo,
        ],
        'analytics' => $analytics,
        'rows'      => $rows,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al consultar el árbol de conteo: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}