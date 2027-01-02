<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
api_require_method('GET');

$plantilla = (int)($_GET['plantilla'] ?? 0);
$bodega    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$tipo      = strtolower(trim((string)($_GET['tipo'] ?? 'boleta'))); // 'boleta' | 'series'

if ($plantilla <= 0 || $bodega === '') {
    api_json(400, ['ok' => false, 'error' => 'Se requieren plantilla y bodega.']);
}

$pdo = db();

if ($tipo === 'series') {
    $stmt = $pdo->prepare("
        SELECT DISTINCT
               ic.Articulo AS Articulo,
               UPPER(LTRIM(RTRIM(ics.SerieNumero))) AS Serie
          FROM dbo.InventarioConteo ic
         INNER JOIN dbo.Articulos a
            ON a.Articulo = ic.Articulo
         INNER JOIN dbo.InventarioConteoSerie ics
            ON ics.idNo_general = ic.idNo_general
         WHERE ic.idNo_Referencia = :plantilla
           AND UPPER(LTRIM(RTRIM(ic.Bodega))) = :bodega
           AND UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, 'ACTIVO')))) <> 'ANULADO'
           AND UPPER(LTRIM(RTRIM(COALESCE(ics.EstadoSerie, 'ACTIVO')))) <> 'ANULADO'
           AND a.RequiereSerie = 1
           AND LTRIM(RTRIM(COALESCE(ics.SerieNumero, ''))) <> ''
         ORDER BY ic.Articulo, Serie
    ");
    $stmt->execute([
        ':plantilla' => $plantilla,
        ':bodega'    => $bodega,
    ]);
    $rows = $stmt->fetchAll();

    $filename = "softland_series_p{$plantilla}_{$bodega}.csv";
    $headers  = ['Articulo', 'Serie'];
    $lines    = array_map(fn($r) => [$r['Articulo'], $r['Serie']], $rows);
} else {
    $stmt = $pdo->prepare("
        SELECT ic.idNo_Referencia AS Plantilla,
               ic.Articulo        AS Articulo,
               ic.Bodega          AS Bodega,
               COALESCE(NULLIF(LTRIM(RTRIM(ic.LocalizacionNombre)), ''), 'SIN_UBIC') AS Ubicacion,
               COALESCE(NULLIF(LTRIM(RTRIM(ic.Lote)), ''), 'ND') AS lote,
               SUM(CAST(ic.Cantidad AS decimal(18,4))) AS Cantidad
          FROM dbo.InventarioConteo ic
         INNER JOIN dbo.Articulos a
            ON a.Articulo = ic.Articulo
         WHERE ic.idNo_Referencia = :plantilla
           AND UPPER(LTRIM(RTRIM(ic.Bodega))) = :bodega
           AND UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, 'ACTIVO')))) <> 'ANULADO'
           AND a.RequiereSerie = 0
         GROUP BY ic.idNo_Referencia,
                  ic.Articulo,
                  ic.Bodega,
                  COALESCE(NULLIF(LTRIM(RTRIM(ic.LocalizacionNombre)), ''), 'SIN_UBIC'),
                  COALESCE(NULLIF(LTRIM(RTRIM(ic.Lote)), ''), 'ND')
         ORDER BY ic.Articulo, Ubicacion, lote
    ");
    $stmt->execute([
        ':plantilla' => $plantilla,
        ':bodega'    => $bodega,
    ]);
    $rows = $stmt->fetchAll();

    $filename = "softland_boleta_p{$plantilla}_{$bodega}.csv";
    $headers  = ['Plantilla', 'Articulo', 'Bodega', 'Ubicacion', 'lote', 'Cantidad'];
    $lines    = array_map(fn($r) => [
        $r['Plantilla'],
        $r['Articulo'],
        $r['Bodega'],
        $r['Ubicacion'],
        $r['lote'],
        (string)(0 + (float)$r['Cantidad']),
    ], $rows);
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel/Softland
fputcsv($out, $headers);
foreach ($lines as $line) {
    fputcsv($out, $line);
}
fclose($out);
exit;