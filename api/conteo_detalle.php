<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
api_require_method('GET');

$pdo = db();

$plantilla = max(1, (int)($_GET['plantilla'] ?? 6));
$bodega    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$rack      = strtoupper(trim((string)($_GET['rack'] ?? '')));
$articulo  = strtoupper(trim((string)($_GET['articulo'] ?? '')));
$ubicacion = strtoupper(trim((string)($_GET['ubicacion'] ?? '')));
$lote      = strtoupper(trim((string)($_GET['lote'] ?? 'DC')));

if ($bodega === '' || $articulo === '') {
    api_json(400, ['ok' => false, 'error' => 'Bodega y artículo son obligatorios.']);
}

try {
    $stmt = $pdo->prepare("
        SELECT
            NoReg,
            clientUuid,
            UPPER(LTRIM(RTRIM(Articulo)))          AS Articulo,
            NArticulo,
            UPPER(LTRIM(RTRIM(Bodega)))            AS Bodega,
            UPPER(LTRIM(RTRIM(Rack)))              AS Rack,
            UPPER(LTRIM(RTRIM(Ubicacion)))         AS Ubicacion,
            UPPER(LTRIM(RTRIM(ISNULL(Lote, 'DC')))) AS Lote,
            Conteo1,
            Conteo2,
            Conteo3,
            COALESCE(Conteo3, Conteo2, Conteo1, Cantidad, 0) AS Cantidad,
            Usuario1,
            Usuario2,
            CONVERT(VARCHAR(19), FechaHora, 120) AS FechaHora,
            ISNULL(Estado, 'ACTIVO') AS Estado,
            Nota,
            MotivoAnulacion
        FROM dbo.WMS_Conteo_Detalle
        WHERE No_Plantilla = :plantilla
          AND UPPER(LTRIM(RTRIM(Bodega))) = :bodega
          AND UPPER(LTRIM(RTRIM(Articulo))) = :articulo
          AND (:rack = '' OR UPPER(LTRIM(RTRIM(Rack))) = :rack)
          AND (:ubicacion = '' OR UPPER(LTRIM(RTRIM(Ubicacion))) = :ubicacion)
          AND UPPER(LTRIM(RTRIM(ISNULL(Lote, 'DC')))) = :lote
        ORDER BY FechaHora DESC, NoReg DESC
    ");
    $stmt->execute([
        ':plantilla' => $plantilla,
        ':bodega'    => $bodega,
        ':rack'      => $rack,
        ':articulo'  => $articulo,
        ':ubicacion' => $ubicacion,
        ':lote'      => $lote,
    ]);

    api_json(200, ['ok' => true, 'rows' => $stmt->fetchAll()]);
} catch (Throwable $e) {
    api_json(500, ['ok' => false, 'error' => 'Error al consultar el detalle atómico.']);
}