<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
api_require_method('GET');

$plantilla = (int)($_GET['plantilla'] ?? 0);
$bodega    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$proveedor = strtoupper(trim((string)($_GET['proveedor'] ?? '')));
$q         = trim((string)($_GET['q'] ?? ''));

$pdo = db();

$plantillas = $pdo->query("
    SELECT idNo_Referencia, Descripcion, Estado, Division
      FROM dbo.PlantillaReferencia
     ORDER BY idNo_Referencia DESC
")->fetchAll();

if ($plantilla <= 0 && !empty($plantillas)) {
    $plantilla = (int)$plantillas[0]['idNo_Referencia'];
}

if ($plantilla <= 0) {
    api_json(404, ['ok' => false, 'error' => 'No existe plantilla de inventario.']);
}

$stmtMeta = $pdo->prepare("
    SELECT TOP (1) idNo_Referencia, Descripcion, Tipo, Estado, Division
      FROM dbo.PlantillaReferencia
     WHERE idNo_Referencia = :p
");
$stmtMeta->execute([':p' => $plantilla]);
$meta = $stmtMeta->fetch();
if (!$meta) {
    api_json(404, ['ok' => false, 'error' => 'Plantilla no encontrada.']);
}

$whereIc = [
    "ic.idNo_Referencia = :p_ic",
    "UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, 'ACTIVO')))) <> 'ANULADO'"
];
$paramsBase = [
    ':p_ic'  => $plantilla,
    ':p_teo' => $plantilla,
    ':p_pec' => $plantilla,
];

if ($bodega !== '') {
    $whereIc[] = "UPPER(LTRIM(RTRIM(ic.Bodega))) = :bod_ic";
    $paramsBase[':bod_ic'] = $bodega;
}
if ($q !== '') {
    $whereIc[] = "(ic.Articulo LIKE :q_ic OR a.Descripcion LIKE :q_ic2 OR COALESCE(a.Proveedor, '') LIKE :q_ic3)";
    $like = '%' . $q . '%';
    $paramsBase[':q_ic']  = $like;
    $paramsBase[':q_ic2'] = $like;
    $paramsBase[':q_ic3'] = $like;
}

$whereIcSql = implode(' AND ', $whereIc);

$extraFilter = [];
if ($bodega !== '') {
    $extraFilter[] = "UPPER(LTRIM(RTRIM(Bodega))) = :bod_f";
    $paramsBase[':bod_f'] = $bodega;
}
if ($proveedor !== '') {
    $extraFilter[] = "UPPER(LTRIM(RTRIM(Proveedor))) = :prov_f";
    $paramsBase[':prov_f'] = $proveedor;
}
if ($q !== '') {
    $extraFilter[] = "(Articulo LIKE :q_f1 OR Descripcion LIKE :q_f2 OR Proveedor LIKE :q_f3)";
    $like = '%' . $q . '%';
    $paramsBase[':q_f1'] = $like;
    $paramsBase[':q_f2'] = $like;
    $paramsBase[':q_f3'] = $like;
}
$extraFilterSql = $extraFilter ? ('WHERE ' . implode(' AND ', $extraFilter)) : '';

$sqlBase = "
    WITH FisicoCons AS (
        SELECT ic.Bodega,
               ic.Articulo,
               SUM(CAST(ic.Cantidad AS decimal(18,4))) AS FisicoUnd
          FROM dbo.InventarioConteo ic
          LEFT JOIN dbo.Articulos a
                 ON a.Articulo = ic.Articulo
         WHERE {$whereIcSql}
         GROUP BY ic.Bodega, ic.Articulo
    ),
    TeoricoCons AS (
        SELECT t.Bodega,
               t.Articulo,
               SUM(CAST(t.CantDisponible AS decimal(18,4))) AS TeoricoUnd,
               MAX(CAST(t.CostoDol AS decimal(12,4))) AS CostoTeoricoUsd
          FROM dbo.Teorico t
         WHERE t.idNo_Referencia = :p_teo
         GROUP BY t.Bodega, t.Articulo
    ),
    PecCosto AS (
        SELECT pec.Bodega,
               pec.Articulo,
               MAX(CAST(pec.CostoUnitarioDolar AS decimal(12,4))) AS CostoPecUsd
          FROM dbo.PlantillaExistenciaCosto pec
         WHERE pec.idNo_Referencia = :p_pec
         GROUP BY pec.Bodega, pec.Articulo
    ),
    AcCosto AS (
        SELECT ac.Bodega,
               ac.Articulo,
               MAX(CAST(ac.CostoDolar AS decimal(12,4))) AS CostoAcUsd
          FROM dbo.ArticuloCosto ac
         GROUP BY ac.Bodega, ac.Articulo
    ),
    Joined AS (
        SELECT COALESCE(f.Bodega, t.Bodega) AS Bodega,
               COALESCE(b.Nombre, COALESCE(f.Bodega, t.Bodega)) AS BodegaNombre,
               COALESCE(NULLIF(LTRIM(RTRIM(a.Proveedor)), ''), 'SIN PROVEEDOR') AS Proveedor,
               COALESCE(f.Articulo, t.Articulo) AS Articulo,
               COALESCE(a.Descripcion, '') AS Descripcion,
               CAST(COALESCE(NULLIF(pec.CostoPecUsd, 0), NULLIF(ac.CostoAcUsd, 0), t.CostoTeoricoUsd, 0) AS decimal(12,4)) AS CostoUndUsd,
               CAST(COALESCE(t.TeoricoUnd, 0) AS decimal(18,4)) AS TeoricoUnd,
               CAST(COALESCE(f.FisicoUnd, 0) AS decimal(18,4)) AS FisicoUnd
          FROM FisicoCons f
          FULL OUTER JOIN TeoricoCons t
            ON t.Bodega = f.Bodega
           AND t.Articulo = f.Articulo
          LEFT JOIN dbo.Articulos a
            ON a.Articulo = COALESCE(f.Articulo, t.Articulo)
          LEFT JOIN dbo.Bodegas b
            ON b.Bodega = COALESCE(f.Bodega, t.Bodega)
          LEFT JOIN PecCosto pec
            ON pec.Bodega = COALESCE(f.Bodega, t.Bodega)
           AND pec.Articulo = COALESCE(f.Articulo, t.Articulo)
          LEFT JOIN AcCosto ac
            ON ac.Bodega = COALESCE(f.Bodega, t.Bodega)
           AND ac.Articulo = COALESCE(f.Articulo, t.Articulo)
    ),
    Base AS (
        SELECT *
          FROM Joined
        {$extraFilterSql}
    )
";

$stmtBod = $pdo->prepare($sqlBase . "
    SELECT Bodega,
           BodegaNombre,
           SUM(TeoricoUnd) AS TeoricoUnd,
           SUM(FisicoUnd) AS FisicoUnd,
           SUM(FisicoUnd - TeoricoUnd) AS DifUnd,
           SUM((FisicoUnd - TeoricoUnd) * CostoUndUsd) AS VariacionCostoUsd
      FROM Base
     GROUP BY Bodega, BodegaNombre
     ORDER BY VariacionCostoUsd ASC, Bodega ASC
");
$stmtBod->execute($paramsBase);
$porBodega = $stmtBod->fetchAll();

$stmtProv = $pdo->prepare($sqlBase . "
    SELECT Proveedor,
           SUM(TeoricoUnd) AS TeoricoUnd,
           SUM(FisicoUnd) AS FisicoUnd,
           SUM(FisicoUnd - TeoricoUnd) AS DifUnd,
           SUM((FisicoUnd - TeoricoUnd) * CostoUndUsd) AS VariacionCostoUsd
      FROM Base
     GROUP BY Proveedor
     ORDER BY VariacionCostoUsd ASC, Proveedor ASC
");
$stmtProv->execute($paramsBase);
$porProveedor = $stmtProv->fetchAll();

$stmtDet = $pdo->prepare($sqlBase . "
    SELECT Proveedor,
           Bodega,
           BodegaNombre,
           Articulo,
           Descripcion,
           CostoUndUsd,
           TeoricoUnd,
           FisicoUnd,
           (FisicoUnd - TeoricoUnd) AS DifUnd,
           (FisicoUnd * CostoUndUsd) AS CostoTotalUsd,
           ((FisicoUnd - TeoricoUnd) * CostoUndUsd) AS DifCostoUsd
      FROM Base
     ORDER BY Proveedor ASC, Bodega ASC, Articulo ASC
");
$stmtDet->execute($paramsBase);
$detallado = $stmtDet->fetchAll();

api_json(200, [
    'ok' => true,
    'meta' => $meta,
    'catalogos' => [
        'plantillas' => $plantillas,
    ],
    'por_bodega' => $porBodega,
    'por_proveedor' => $porProveedor,
    'detallado' => $detallado,
]);