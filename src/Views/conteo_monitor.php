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
            <button type="button" class="btn-icon" id="btnRefrescar" title="Refrescar desde SQL">↻ Refrescar</button>
            <button type="button" class="btn-icon" id="btnExportCsv" title="Exportar CSV Softland por bodega">⬇ CSV Softland</button>
            <button type="button" class="btn-icon" id="btnBoleta" title="Abrir boleta imprimible tamaño carta">🖨 Boleta</button>
        </div>
    </header>

    <div class="monitor-toolbar">
        <select id="fPlantilla" aria-label="Plantilla">
            <option value="">Cargando plantillas...</option>
        </select>
        <select id="fBodega" aria-label="Bodega">
            <option value="">Todas las bodegas</option>
        </select>
        <input id="fRack" type="text" placeholder="Rack (ej. RACK 14, Messanini)" />
        <select id="fCruce" aria-label="Cruce">
            <option value="TODOS">Todos los cruces</option>
            <option value="NO_CONTADO">Solo teórico (pendiente)</option>
            <option value="NO_EN_TEORICO">Fuera de corte</option>
            <option value="DIF">Con diferencia</option>
            <option value="DIF_RONDAS">Δ C2-C1 distinto de 0</option>
        </select>
        <input id="fBuscar" type="search" placeholder="Código, descripción, lote o ubicación" />
        <label class="chk-inline">
            <input id="fSoloDif" type="checkbox" /> Solo diferencias (CSV)
        </label>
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
        <table class="monitor-table">
            <thead>
                <tr>
                    <th>Nivel / Clave</th>
                    <th>Cobertura (n/N)</th>
                    <th>Teórico</th>
                    <th>C1</th>
                    <th>C2</th>
                    <th>C3</th>
                    <th>Físico</th>
                    <th>Dif. Und</th>
                    <th>Dif. USD</th>
                    <th>Δ C2-C1</th>
                    <th>Estado / Acciones</th>
                </tr>
            </thead>
            <tbody id="monitorBody"></tbody>
        </table>
    </div>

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