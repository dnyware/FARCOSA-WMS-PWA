<?php
declare(strict_types=1);

$plantillaQuery = (int)($_GET['plantilla'] ?? 0);
$bodegaQuery    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$proveedorQuery = strtoupper(trim((string)($_GET['proveedor'] ?? '')));
$qQuery         = trim((string)($_GET['q'] ?? ''));
?>
<link rel="stylesheet" href="/assets/css/conteo_monitor.css?v=<?= time() ?>">
<div class="monitor-wrap resultados-ux" id="conteo-resultados-app">
  <!-- 1. Títulos y acciones -->
  <div class="monitor-header res-card">
    <div>
      <h2 class="res-title">Resultados de Toma Física</h2>
      <div id="monitorMeta" class="muted">Cargando plantilla...</div>
    </div>
    <div class="monitor-actions res-actions">
      <a class="btn-outline res-btn" href="/?r=conteo&amp;plantilla=<?= $plantillaQuery ?>&amp;bodega=<?= urlencode($bodegaQuery) ?>">← Monitor</a>
      <button type="button" class="btn-outline res-btn" id="btnBoletaCsv">Boleta</button>
      <button type="button" class="btn-outline res-btn" id="btnSeriesCsv">Series CSV</button>
      <button type="button" class="btn-outline res-btn" id="btnRefrescarRes" title="Refrescar">↻</button>
      <button type="button" class="btn-outline res-btn" id="btnExportResultadosCsv">CSV</button>
      
    </div>
  </div>

  <!-- 2. Filtros + modo de drill-down -->
  <div class="monitor-filters res-card res-filters">
    <select id="fPlantilla" aria-label="Plantilla">
      <?php if ($plantillaQuery > 0): ?>
        <option value="<?= $plantillaQuery ?>" selected>#<?= $plantillaQuery ?></option>
      <?php endif; ?>
    </select>
    <select id="fBodega" aria-label="Bodega">
      <option value="">Todas las bodegas</option>
    </select>
    <select id="fProveedor" aria-label="Proveedor">
      <option value="">Todos los proveedores</option>
    </select>
    <input type="text" id="fBuscar" value="<?= htmlspecialchars($qQuery, ENT_QUOTES, 'UTF-8') ?>" placeholder="Artículo, descripción o proveedor" />
    <select id="fVistaRes" aria-label="Vista de resultados">
      <option value="bodega" selected>Drill-down: Por Bodega</option>
      <option value="proveedor">Drill-down: Por Proveedor</option>
      <option value="detallado">Drill-down: Detallado</option>
    </select>
    <button type="button" class="btn-outline res-btn" id="btnLimpiarResultados" title="Limpiar filtros">✕</button>

    <div class="res-chips-inline">
      <div id="chipsBodega" class="res-chips" aria-label="Filtro rápido por bodega"></div>
      <div id="chipsProveedor" class="res-chips" aria-label="Filtro rápido por proveedor"></div>
    </div>
  </div>

  <!-- 3. Tabla de datos por drill-down -->
  <div class="res-card res-table-card">
    <div id="resultadosBreadcrumb" class="res-breadcrumb"></div>
    <div id="resultadosBody" class="resultados-body">
      <div class="muted">Consultando SQL Server...</div>
    </div>
  </div>
</div>

<script type="module">
  import { initConteoResultados } from '/assets/js/conteo_resultados.js?v=<?= time() ?>';
  initConteoResultados({
    plantilla: <?= $plantillaQuery ?>,
    bodega: <?= json_encode($bodegaQuery) ?>,
    proveedor: <?= json_encode($proveedorQuery) ?>,
    q: <?= json_encode($qQuery) ?>
  });
</script>