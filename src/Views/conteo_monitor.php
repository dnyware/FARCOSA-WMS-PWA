<?php
declare(strict_types=1);

$plantillaParam = isset($_GET['plantilla']) && $_GET['plantilla'] !== '' ? max(0, (int)$_GET['plantilla']) : 0;
$bodegaParam    = strtoupper(trim((string)($_GET['bodega'] ?? '')));
$rolActual      = strtoupper(trim((string)($_SESSION['rol'] ?? $_SESSION['role_code'] ?? 'SUPERVISOR')));
$verAsset       = (string)time();
?>
<link rel="stylesheet" href="/assets/css/conteo_monitor.css?v=<?= htmlspecialchars($verAsset, ENT_QUOTES, 'UTF-8') ?>">

<section class="wms-monitor"
         data-plantilla="<?= (int)$plantillaParam ?>"
         data-bodega="<?= htmlspecialchars($bodegaParam, ENT_QUOTES, 'UTF-8') ?>"
         data-rol="<?= htmlspecialchars($rolActual, ENT_QUOTES, 'UTF-8') ?>">
    <header class="monitor-header">
        <div>
            <h1>Monitor de Conteo Físico</h1>
            <p class="monitor-subtitle" id="monitorMeta">Cargando contexto de plantilla y división...</p>
        </div>
        <div class="monitor-actions">
            <button type="button" class="btn-icon" id="btnRefrescar" title="Refrescar desde SQL" aria-label="Refrescar">↻</button>
            <button type="button" class="btn-icon" id="btnExportCsv" title="Exportar CSV Softland por bodega" aria-label="Exportar CSV">⬇ CSV</button>
            <button type="button" class="btn-icon" id="btnBoleta" title="Abrir boleta imprimible tamaño carta" aria-label="Boleta">🖨</button>
        </div>
    </header>

    <div class="monitor-toolbar">
        <select id="fPlantilla" aria-label="Plantilla">
            <option value="">Cargando plantillas...</option>
        </select>
        <select id="fBodega" aria-label="Bodega">
            <option value="">Todas las bodegas</option>
        </select>
        <select id="fUsuario" aria-label="Usuario">
            <option value="">Todos los usuarios</option>
        </select>
        <input id="fRack" type="text" placeholder="Rack (ej. RACK A)" />
        <select id="fCruce" aria-label="Cruce">
            <option value="TODOS">Todos los cruces</option>
            <option value="NO_EN_TEORICO">Fuera de corte</option>
            <option value="DIF">Con diferencia</option>
        </select>
        <input id="fBuscar" type="search" placeholder="Código, descripción, lote, serie, usuario o ubicación" />
        <label class="chk-inline">
            <input id="fSoloDif" type="checkbox" /> Solo dif. (CSV)
        </label>
        <button type="button" class="btn-outline" id="btnLimpiarFiltros" title="Limpiar filtros">✕</button>
    </div>

    <div id="monitorKpis" class="kpi-grid"></div>

    <div class="analytics-grid">
        <div class="panel-card">
            <div class="panel-title">Puente financiero (USD)</div>
            <div id="waterfallBox" class="waterfall-strip"></div>
        </div>
        <div class="panel-card">
            <div class="panel-title">Top 10 varianza (Pareto USD)</div>
            <div id="paretoBox" class="pareto-list"></div>
        </div>
    </div>

    <div class="table-wrap">
        <table class="monitor-table" id="tablaRegistros">
            <thead id="monitorThead"></thead>
            <tbody id="monitorBody"></tbody>
        </table>
    </div>

    <div id="monitorPager" class="pager-bar"></div>
    <div id="conteo-monitor-app"></div>
    <aside id="editorDrawer" class="drawer hidden" aria-live="polite"></aside>
</section>

<script type="module">
    import { initConteoMonitor } from '/assets/js/conteo_monitor.js?v=<?= htmlspecialchars($verAsset, ENT_QUOTES, 'UTF-8') ?>';
    const root = document.querySelector('.wms-monitor');
    initConteoMonitor('conteo-monitor-app', {
        plantilla: Number(root?.dataset.plantilla || 0),
        bodega: root?.dataset.bodega || '',
        rol: root?.dataset.rol || 'SUPERVISOR'
    }).catch((err) => {
        const meta = document.getElementById('monitorMeta');
        if (meta) meta.textContent = 'Error inicializando monitor: ' + (err?.message || err);
    });
</script>