<?php
declare(strict_types=1);

$plantillaQuery = (int)($_GET['plantilla'] ?? 0);
$bodegaQuery    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$usuarioQuery   = strtoupper(trim((string)($_GET['usuario'] ?? '')));
$rackQuery      = strtoupper(trim((string)($_GET['rack'] ?? '')));
$qQuery         = trim((string)($_GET['q'] ?? ''));

$pdo = db();

// 1. Metadata de la plantilla (solo columnas confirmadas en el catálogo)
$stmtMeta = $pdo->prepare("
    SELECT TOP (1) idNo_Referencia, Descripcion, Division, Estado, FechaInicio, FechaFinal
      FROM dbo.PlantillaReferencia
     WHERE idNo_Referencia = :p
");
$stmtMeta->execute([':p' => $plantillaQuery]);
$meta = $stmtMeta->fetch();

if (!$meta) {
    echo '<div style="padding:20px;font-family:sans-serif;">Plantilla no encontrada.</div>';
    return;
}

// 2. Filtros dinámicos (mismos que el Monitor)
$where = [
    "ic.idNo_Referencia = :p",
    "UPPER(LTRIM(RTRIM(COALESCE(ic.EstadoRegistro, 'ACTIVO')))) <> 'ANULADO'"
];
$params = [':p' => $plantillaQuery];

if ($bodegaQuery !== '') {
    $where[] = "UPPER(LTRIM(RTRIM(ic.Bodega))) = :bodega";
    $params[':bodega'] = $bodegaQuery;
}
if ($usuarioQuery !== '') {
    $where[] = "UPPER(LTRIM(RTRIM(ic.Createby))) = :usuario";
    $params[':usuario'] = $usuarioQuery;
}
if ($rackQuery !== '') {
    $where[] = "UPPER(LTRIM(RTRIM(COALESCE(ic.Rack, '')))) LIKE :rack";
    $params[':rack'] = '%' . $rackQuery . '%';
}
if ($qQuery !== '') {
    $where[] = "(ic.Articulo LIKE :q1 OR COALESCE(a.Descripcion, '') LIKE :q2 OR COALESCE(a.Proveedor, '') LIKE :q3)";
    $like = '%' . $qQuery . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

$whereSql = implode(' AND ', $where);

// 3. Agrupación por Artículo / Bodega / Rack-Ubicación con Conteo 1 y Conteo 2
$sql = "
    SELECT ic.Articulo,
           COALESCE(a.Descripcion, '') AS NombreProducto,
           COALESCE(NULLIF(LTRIM(RTRIM(a.Proveedor)), ''), 'SIN PROVEEDOR') AS Proveedor,
           COALESCE(NULLIF(LTRIM(RTRIM(ic.Rack)), ''), '') +
             CASE
               WHEN NULLIF(LTRIM(RTRIM(ic.LocalizacionNombre)), '') IS NOT NULL
                 THEN '-' + LTRIM(RTRIM(ic.LocalizacionNombre))
               ELSE ''
             END AS RackUbicacion,
           ic.Bodega,
           MAX(CASE WHEN ic.Conteo = 1 THEN COALESCE(u.NombreCompleto, ic.Createby) END) AS Responsable1,
           MAX(CASE WHEN ic.Conteo = 2 THEN COALESCE(u.NombreCompleto, ic.Createby) END) AS Responsable2,
           SUM(CASE WHEN ic.Conteo = 1 THEN CAST(ic.Cantidad AS decimal(18,4)) ELSE 0 END) AS Conteo1,
           SUM(CASE WHEN ic.Conteo = 2 THEN CAST(ic.Cantidad AS decimal(18,4)) ELSE 0 END) AS Conteo2,
           MAX(CASE WHEN ic.Conteo = 1 THEN 1 ELSE 0 END) AS TieneC1,
           MAX(CASE WHEN ic.Conteo = 2 THEN 1 ELSE 0 END) AS TieneC2,
           MIN(ic.FechaHora) AS FechaInicioReg,
           MAX(ic.FechaHora) AS FechaFinReg,
           MAX(COALESCE(ic.Nota, '')) AS Observaciones
      FROM dbo.InventarioConteo ic
      LEFT JOIN dbo.Articulos a ON a.Articulo = ic.Articulo
      LEFT JOIN dbo.UsuariosApp u ON u.Usuario = ic.Createby
     WHERE {$whereSql}
     GROUP BY ic.Articulo,
              COALESCE(a.Descripcion, ''),
              COALESCE(NULLIF(LTRIM(RTRIM(a.Proveedor)), ''), 'SIN PROVEEDOR'),
              COALESCE(NULLIF(LTRIM(RTRIM(ic.Rack)), ''), ''),
              ic.LocalizacionNombre,
              ic.Bodega
     ORDER BY ic.Bodega ASC, Proveedor ASC, ic.Articulo ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$fechaInicio = !empty($rows[0]['FechaInicioReg'])
    ? date('d/m/Y H:i', strtotime((string)$rows[0]['FechaInicioReg']))
    : (!empty($meta['FechaInicio']) ? date('d/m/Y', strtotime((string)$meta['FechaInicio'])) : '');

$fechasFin = array_filter(array_column($rows, 'FechaFinReg'));
$fechaFinal = !empty($fechasFin)
    ? date('d/m/Y H:i', strtotime((string)max($fechasFin)))
    : (!empty($meta['FechaFinal']) ? date('d/m/Y', strtotime((string)$meta['FechaFinal'])) : '');

function actaEsc(mixed $v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function actaNum(float $n): string {
    return fmod($n, 1.0) == 0.0 ? number_format($n, 0, '.', ',') : number_format($n, 2, '.', ',');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Acta de Levantamiento de Inventario Físico - Plantilla #<?= (int)$meta['idNo_Referencia'] ?></title>
  <style>
    @page { size: letter landscape; margin: 10mm; }
    * { box-sizing: border-box; }
    body {
      font-family: Arial, Helvetica, sans-serif;
      color: #0f172a;
      margin: 0;
      padding: 12px;
      font-size: 10px;
      background: #fff;
    }
    .no-print {
      display: flex;
      gap: 8px;
      margin-bottom: 12px;
      padding: 8px 12px;
      background: #f1f5f9;
      border-radius: 8px;
    }
    .no-print button {
      padding: 6px 14px;
      border: 1px solid #0f172a;
      background: #0f172a;
      color: #fff;
      border-radius: 6px;
      cursor: pointer;
      font-size: 12px;
    }
    .no-print button.sec {
      background: #fff;
      color: #0f172a;
    }
    .acta-header {
      text-align: center;
      margin-bottom: 8px;
    }
    .acta-header h1 {
      margin: 0;
      font-size: 14px;
      letter-spacing: 0.5px;
    }
    .acta-header h2 {
      margin: 2px 0 6px;
      font-size: 12px;
      font-weight: 700;
    }
    .acta-meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border: 1px solid #000;
      padding: 5px 8px;
      margin-bottom: 8px;
      font-size: 10px;
      gap: 10px;
      flex-wrap: wrap;
    }
    .acta-table {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
    }
    .acta-table th,
    .acta-table td {
      border: 1px solid #000;
      padding: 4px 5px;
      vertical-align: middle;
      word-wrap: break-word;
    }
    .acta-table thead th {
      background: #e2e8f0;
      font-size: 9px;
      text-align: center;
      font-weight: 700;
    }
    .num { text-align: right; font-variant-numeric: tabular-nums; }
    .ctr { text-align: center; }
    .vacio {
      background: linear-gradient(
        to top left,
        transparent calc(50% - 0.5px),
        rgba(15, 23, 42, 0.35) 50%,
        transparent calc(50% + 0.5px)
      );
    }
    .acta-footer {
      margin-top: 10px;
      font-size: 9.5px;
    }
    .nota {
      margin-bottom: 28px;
      font-weight: 600;
    }
    .firma-box {
      width: 260px;
      border-top: 1px solid #000;
      padding-top: 4px;
      text-align: center;
      font-weight: 700;
    }
    @media print {
      body { padding: 0; }
      .no-print { display: none !important; }
      .acta-table thead { display: table-header-group; }
      .acta-table tr { page-break-inside: avoid; }
    }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
    <button type="button" class="sec" onclick="window.close()">Cerrar</button>
  </div>

  <div class="acta-header">
    <h1>FARCOSA</h1>
    <h2>LEVANTAMIENTO DE INVENTARIO FISICO</h2>
  </div>

  <div class="acta-meta">
    <div><strong>Plantilla:</strong> #<?= (int)$meta['idNo_Referencia'] ?> — <?= actaEsc($meta['Descripcion']) ?> (<?= actaEsc($meta['Division']) ?>)</div>
    <div><strong>Fecha/Hora inicio:</strong> <?= actaEsc($fechaInicio) ?></div>
    <div><strong>Fecha/Hora final:</strong> <?= actaEsc($fechaFinal) ?></div>
  </div>

  <table class="acta-table">
    <thead>
      <tr>
        <th style="width: 30px;">No</th>
        <th style="width: 92px;">Código</th>
        <th style="width: 205px;">Nombre del Producto</th>
        <th style="width: 95px;">Proveedor</th>
        <th style="width: 82px;">RACK-Ubicación</th>
        <th style="width: 44px;">Bodega</th>
        <th style="width: 90px;">Responsable 1</th>
        <th style="width: 90px;">Responsable 2</th>
        <th style="width: 48px;">Conteo 1</th>
        <th style="width: 48px;">Conteo 2</th>
        <th style="width: 50px;">Diferencia</th>
        <th style="width: 95px;">Observaciones</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr>
          <td colspan="12" class="ctr" style="padding:14px;">Sin registros activos para los filtros seleccionados.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($rows as $i => $r):
          $c1 = (float)$r['Conteo1'];
          $c2 = (float)$r['Conteo2'];
          $tieneC1 = (int)$r['TieneC1'] === 1;
          $tieneC2 = (int)$r['TieneC2'] === 1;
          $dif = ($tieneC1 && $tieneC2) ? ($c1 - $c2) : null;
        ?>
        <tr>
          <td class="ctr"><?= $i + 1 ?></td>
          <td><?= actaEsc($r['Articulo']) ?></td>
          <td><?= actaEsc($r['NombreProducto']) ?></td>
          <td><?= actaEsc($r['Proveedor']) ?></td>
          <td class="ctr"><?= actaEsc($r['RackUbicacion']) ?></td>
          <td class="ctr"><?= actaEsc($r['Bodega']) ?></td>
          <td class="<?= empty($r['Responsable1']) ? 'vacio' : '' ?>"><?= actaEsc($r['Responsable1'] ?? '') ?></td>
          <td class="<?= empty($r['Responsable2']) ? 'vacio' : '' ?>"><?= actaEsc($r['Responsable2'] ?? '') ?></td>
          <td class="num <?= !$tieneC1 ? 'vacio' : '' ?>"><?= $tieneC1 ? actaNum($c1) : '' ?></td>
          <td class="num <?= !$tieneC2 ? 'vacio' : '' ?>"><?= $tieneC2 ? actaNum($c2) : '' ?></td>
          <td class="num <?= $dif === null ? 'vacio' : '' ?>"><?= $dif !== null ? actaNum($dif) : '' ?></td>
          <td class="<?= trim((string)$r['Observaciones']) === '' ? 'vacio' : '' ?>"><?= actaEsc($r['Observaciones']) ?></td>
        </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="acta-footer">
    <div class="nota">Nota 1: No dejar espacios en blanco en el formato, los espacios vacíos trazar línea diagonal.</div>
    <div class="firma-box">Contador (Nombre y Firma)</div>
  </div>
</body>
</html>