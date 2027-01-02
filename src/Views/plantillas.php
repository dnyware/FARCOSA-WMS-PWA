<?php
declare(strict_types=1);

/**
 * @var string $csrfToken
 * @var ?string $flashOk
 * @var ?string $flashErr
 * @var string $filtroBuscar
 * @var string $filtroTipo
 * @var string $filtroDivision
 * @var string $filtroEstado
 * @var list<array<string, mixed>> $plantillas
 * @var array<int, int> $conteosLotes
 * @var array<int, int> $conteosSeries
 * @var bool $canImport
 */

$csrfToken      = isset($csrfToken) ? (string) $csrfToken : '';
$flashOk        = $flashOk ?? null;
$flashErr       = $flashErr ?? null;
$filtroBuscar   = (string) ($filtroBuscar ?? '');
$filtroTipo     = (string) ($filtroTipo ?? '');
$filtroDivision = (string) ($filtroDivision ?? '');
$filtroEstado   = (string) ($filtroEstado ?? '');
$plantillas     = is_array($plantillas ?? null) ? $plantillas : [];
$conteosLotes   = is_array($conteosLotes ?? null) ? $conteosLotes : [];
$conteosSeries  = is_array($conteosSeries ?? null) ? $conteosSeries : [];
$canImport      = (bool) ($canImport ?? false);

$canCrear  = Auth::can('PLANTILLAS.CREAR');
$canEstado = Auth::can('PLANTILLAS.ESTADO');
?>

<style>
  .wms-table thead th {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #334155;
    border-bottom: 1px solid #cbd5e1;
    white-space: nowrap;
  }
  .wms-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 30px;
    padding: 0;
    border-radius: 6px;
  }
  .wms-switch-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 30px;
    padding: 0;
    border-radius: 6px;
    border: 1px solid #f59e0b;
    background: #fffbeb;
    color: #d97706;
  }
  .wms-switch-btn.is-off {
    border-color: #94a3b8;
    background: #f8fafc;
    color: #64748b;
  }
</style>

<div class="wms-card p-3 p-md-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <h4 class="mb-0 fw-bold">Plantillas de Referencia</h4>
      <div class="text-muted small">
        <span class="wms-pill-code me-1">PLANTILLAS</span>
        Agrupación de ejercicios de conteo (<code>dbo.PlantillaReferencia</code>)
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php if ($canCrear): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalPlantilla" id="btnNuevaPlantilla">
          <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva Plantilla
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($flashOk !== null): ?>
  <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
    <i class="bi bi-check-circle me-1" aria-hidden="true"></i><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
  </div>
<?php endif; ?>

<?php if ($flashErr !== null): ?>
  <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
  </div>
<?php endif; ?>

<div class="wms-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="fw-semibold">
      <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>Catálogo de Plantillas
    </div>
    <form method="get" action="/" class="d-flex flex-wrap gap-2 align-items-center">
      <input type="hidden" name="r" value="plantillas">
      <label for="pltFiltroQ" class="visually-hidden">Buscar plantilla</label>
      <input id="pltFiltroQ" type="text" name="q" class="form-control form-control-sm" style="width:200px;" value="<?= htmlspecialchars($filtroBuscar, ENT_QUOTES, 'UTF-8') ?>" placeholder="ID, descripción o nota...">
      <label for="pltFiltroTipo" class="visually-hidden">Tipo</label>
      <select id="pltFiltroTipo" name="tipo" class="form-select form-select-sm" style="width:130px;">
        <option value="" <?= $filtroTipo === '' ? 'selected' : '' ?>>Todo tipo</option>
        <option value="A" <?= $filtroTipo === 'A' ? 'selected' : '' ?>>A · Anual</option>
        <option value="C" <?= $filtroTipo === 'C' ? 'selected' : '' ?>>C · Cíclico</option>
      </select>
      <label for="pltFiltroDivision" class="visually-hidden">División</label>
      <select id="pltFiltroDivision" name="division" class="form-select form-select-sm" style="width:140px;">
        <option value="" <?= $filtroDivision === '' ? 'selected' : '' ?>>Todas div.</option>
        <option value="FARMACO" <?= $filtroDivision === 'FARMACO' ? 'selected' : '' ?>>FARMACO</option>
        <option value="CONSUMO" <?= $filtroDivision === 'CONSUMO' ? 'selected' : '' ?>>CONSUMO</option>
      </select>
      <label for="pltFiltroEstado" class="visually-hidden">Estado</label>
      <select id="pltFiltroEstado" name="estado" class="form-select form-select-sm" style="width:140px;">
        <option value="" <?= $filtroEstado === '' ? 'selected' : '' ?>>Todos</option>
        <option value="A" <?= $filtroEstado === 'A' ? 'selected' : '' ?>>A · Activa</option>
        <option value="P" <?= $filtroEstado === 'P' ? 'selected' : '' ?>>P · Proceso</option>
        <option value="C" <?= $filtroEstado === 'C' ? 'selected' : '' ?>>C · Cerrada</option>
      </select>
      <button type="submit" class="btn btn-dark btn-sm">
        <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filtrar
      </button>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle wms-table mb-0">
      <thead>
        <tr>
          <th>REF #</th>
          <th>DESCRIPCIÓN</th>
          <th>TIPO</th>
          <th>DIVISIÓN</th>
          <th>INICIO</th>
          <th>FINAL</th>
          <th>ESTADO</th>
          <th>CARGA (ITEMS / NIO / USD)</th>
          <th>DETALLE (L / S)</th>
          <th>NOTA</th>
          <th class="text-end">ACCIONES</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($plantillas)): ?>
          <tr>
            <td colspan="11" class="text-center text-muted py-4">No hay plantillas registradas.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($plantillas as $p): ?>
            <?php
              $idRef      = (int) ($p['idNo_Referencia'] ?? 0);
              $desc       = (string) ($p['Descripcion'] ?? '');
              $tipo       = strtoupper(trim((string) ($p['Tipo'] ?? '')));
              $division   = strtoupper(trim((string) ($p['Division'] ?? '')));
              $estado     = strtoupper(trim((string) ($p['Estado'] ?? '')));
              $fIni       = substr((string) ($p['FechaInicio'] ?? ''), 0, 10);
              $fFin       = substr((string) ($p['FechaFinal'] ?? ''), 0, 10);
              $nota       = (string) ($p['Nota'] ?? '');
              $totItems   = (int) ($p['TotalCargados'] ?? 0);
              $totLocal   = (float) ($p['TotalLocal'] ?? 0);
              $totUsd     = (float) ($p['TotalDolar'] ?? 0);
              $cntLotes   = (int) ($conteosLotes[$idRef] ?? 0);
              $cntSeries  = (int) ($conteosSeries[$idRef] ?? 0);
              $activa     = $estado === 'A';
              $cerrada    = $estado === 'C';
              $divValida  = in_array($division, ['FARMACO', 'CONSUMO'], true);
              $puedeCarga = !$cerrada && $divValida;
              $nextEst    = $activa ? 'P' : 'A';
              $lblEst     = $activa ? 'Pasar a Proceso (P)' : 'Activar (A)';
              $tipoLbl    = match ($tipo) {
                  'A' => 'A · Anual',
                  'C' => 'C · Cíclico',
                  default => $tipo !== '' ? $tipo : '—',
              };
            ?>
            <tr>
              <td><span class="wms-pill-code">#<?= $idRef ?></span></td>
              <td class="fw-semibold"><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-nowrap"><span class="badge text-bg-light border text-dark"><?= htmlspecialchars($tipoLbl, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td class="text-nowrap">
                <?php if ($division === 'FARMACO'): ?>
                  <span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle">FARMACO</span>
                <?php elseif ($division === 'CONSUMO'): ?>
                  <span class="badge text-bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">CONSUMO</span>
                <?php else: ?>
                  <span class="badge text-bg-danger-subtle text-danger border border-danger-subtle"><?= htmlspecialchars($division !== '' ? $division : 'SIN DIV.', ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </td>
              <td class="small text-nowrap"><?= htmlspecialchars($fIni, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small text-nowrap"><?= htmlspecialchars($fFin, ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($estado === 'A'): ?>
                  <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle px-2 py-1">A · Activa</span>
                <?php elseif ($estado === 'P'): ?>
                  <span class="badge rounded-pill text-bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">P · Proceso</span>
                <?php elseif ($estado === 'C'): ?>
                  <span class="badge rounded-pill text-bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">C · Cerrada</span>
                <?php else: ?>
                  <span class="badge rounded-pill text-bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1"><?= htmlspecialchars($estado, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </td>
              <td class="small text-nowrap">
                <span class="badge text-bg-light border text-dark"><?= $totItems ?></span>
                <span class="ms-1"><?= number_format($totLocal, 2) ?></span>
                <span class="text-muted ms-1">/ $<?= number_format($totUsd, 2) ?></span>
              </td>
              <td class="small text-nowrap">
                <span class="badge text-bg-light border text-dark" title="Lotes">L: <?= $cntLotes ?></span>
                <span class="badge text-bg-light border text-dark ms-1" title="Series">S: <?= $cntSeries ?></span>
              </td>
              <td class="small text-muted"><?= htmlspecialchars($nota !== '' ? $nota : '—', ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-end text-nowrap">
                <?php if ($canImport): ?>
                  <button
                    type="button"
                    class="btn btn-outline-success wms-action-btn btn-cargar-costos me-1"
                    title="<?= $puedeCarga ? 'Carga Masiva (Costos, Lotes y Series)' : 'Bloqueado: plantilla cerrada o sin división válida' ?>"
                    aria-label="Carga Masiva (Costos, Lotes y Series)"
                    data-bs-toggle="modal"
                    data-bs-target="#modalCargaCostos"
                    data-id="<?= $idRef ?>"
                    data-estado="<?= htmlspecialchars($estado, ENT_QUOTES, 'UTF-8') ?>"
                    data-division="<?= htmlspecialchars($division, ENT_QUOTES, 'UTF-8') ?>"
                    <?= $puedeCarga ? '' : 'disabled' ?>
                  >
                    <i class="bi bi-cloud-upload" role="img" aria-label="Carga Masiva"></i>
                  </button>
                <?php endif; ?>

                <a
                  href="/?r=plantillas&export=existencia_costos_csv&id=<?= $idRef ?>"
                  class="btn btn-outline-secondary wms-action-btn me-1"
                  title="<?= $totItems > 0 ? 'Exportar CSV Costos importado' : 'Descargar CSV Costos (solo encabezados)' ?>"
                  aria-label="Exportar CSV Costos"
                >
                  <i class="bi bi-download" role="img" aria-label="Exportar CSV Costos"></i>
                </a>

                <?php if ($canCrear): ?>
                  <button
                    type="button"
                    class="btn btn-outline-primary wms-action-btn btn-editar-plantilla me-1"
                    title="Editar"
                    aria-label="Editar"
                    data-bs-toggle="modal"
                    data-bs-target="#modalPlantilla"
                    data-id="<?= $idRef ?>"
                    data-desc="<?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?>"
                    data-tipo="<?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>"
                    data-division="<?= htmlspecialchars($division, ENT_QUOTES, 'UTF-8') ?>"
                    data-estado="<?= htmlspecialchars($estado, ENT_QUOTES, 'UTF-8') ?>"
                    data-fini="<?= htmlspecialchars($fIni, ENT_QUOTES, 'UTF-8') ?>"
                    data-ffin="<?= htmlspecialchars($fFin, ENT_QUOTES, 'UTF-8') ?>"
                    data-nota="<?= htmlspecialchars($nota, ENT_QUOTES, 'UTF-8') ?>"
                  >
                    <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
                  </button>
                <?php endif; ?>

                <?php if ($canEstado): ?>
                  <form method="post" action="/?r=plantillas" class="d-inline" onsubmit="return confirm('¿<?= $lblEst ?> plantilla #<?= $idRef ?>?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_estado_plantilla">
                    <input type="hidden" name="idNo_Referencia" value="<?= $idRef ?>">
                    <input type="hidden" name="Estado" value="<?= htmlspecialchars($nextEst, ENT_QUOTES, 'UTF-8') ?>">
                    <button
                      type="submit"
                      class="wms-switch-btn <?= $activa ? '' : 'is-off' ?>"
                      title="<?= $lblEst ?>"
                      aria-label="<?= $lblEst ?>"
                    >
                      <i class="bi <?= $activa ? 'bi-toggle-on' : 'bi-toggle-off' ?> fs-5" role="img" aria-label="<?= $lblEst ?>"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canImport): ?>
  <div class="modal fade" id="modalCargaCostos" tabindex="-1" aria-labelledby="modalCargaCostosLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modalCargaCostosLabel">
            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Carga Masiva por Plantilla
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>

        <div class="modal-body">
          <div class="mb-3">
            <label for="cargaIdRefGlobal" class="form-label small fw-semibold">Plantilla de Referencia *</label>
            <select id="cargaIdRefGlobal" class="form-select form-select-sm" required>
              <option value="">Selecciona...</option>
              <?php foreach ($plantillas as $p): ?>
                <?php
                  $idOpt      = (int) ($p['idNo_Referencia'] ?? 0);
                  $estOpt     = strtoupper(trim((string) ($p['Estado'] ?? '')));
                  $divOpt     = strtoupper(trim((string) ($p['Division'] ?? '')));
                  $optBloq    = ($estOpt === 'C') || !in_array($divOpt, ['FARMACO', 'CONSUMO'], true);
                ?>
                <option
                  value="<?= $idOpt ?>"
                  data-estado="<?= htmlspecialchars($estOpt, ENT_QUOTES, 'UTF-8') ?>"
                  data-division="<?= htmlspecialchars($divOpt, ENT_QUOTES, 'UTF-8') ?>"
                  <?= $optBloq ? 'disabled' : '' ?>
                >
                  #<?= $idOpt ?> — <?= htmlspecialchars((string) ($p['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?> [<?= htmlspecialchars($divOpt ?: '?', ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($estOpt ?: '?', ENT_QUOTES, 'UTF-8') ?>]
                </option>
              <?php endforeach; ?>
            </select>
            <div class="alert alert-warning py-1 px-2 small mt-2 d-none" id="alertaGuardCarga"></div>
          </div>

          <ul class="nav nav-tabs mb-3" id="tabsCargaPlantilla" role="tablist">
            <li class="nav-item" role="presentation">
              <button class="nav-link active" id="tab-costos-btn" data-bs-toggle="tab" data-bs-target="#tab-costos" type="button" role="tab">
                Existencia y Costos
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="tab-lotes-btn" data-bs-toggle="tab" data-bs-target="#tab-lotes" type="button" role="tab">
                Lotes (<code>Ex_Lote</code>)
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button class="nav-link" id="tab-series-btn" data-bs-toggle="tab" data-bs-target="#tab-series" type="button" role="tab">
                Series (<code>Ex_Serie</code>)
              </button>
            </li>
          </ul>

          <div class="tab-content">
            <div class="tab-pane fade show active" id="tab-costos" role="tabpanel">
              <form method="post" action="/?r=plantillas" enctype="multipart/form-data" class="row g-3 form-carga-plantilla">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="carga_masiva_existencia_costos">
                <input type="hidden" name="idNo_Referencia" class="js-id-ref-sync" value="">

                <div class="col-md-4">
                  <label for="cargaBodDef" class="form-label small fw-semibold">Bodega defecto</label>
                  <input type="text" name="BodegaDefault" id="cargaBodDef" class="form-control form-control-sm text-uppercase" maxlength="4" placeholder="EJ. C01">
                </div>
                <div class="col-md-4">
                  <label for="cargaMonDef" class="form-label small fw-semibold">Moneda defecto</label>
                  <select name="MonedaDefault" id="cargaMonDef" class="form-select form-select-sm">
                    <option value="NIO" selected>NIO</option>
                    <option value="USD">USD</option>
                  </select>
                </div>
                <div class="col-md-4">
                  <label for="tasaCambioCostos" class="form-label small fw-semibold">Tasa de cambio (NIO/USD) *</label>
                  <input type="number" name="tasa_cambio" id="tasaCambioCostos" class="form-control form-control-sm" step="0.0001" min="0.0001" placeholder="Ej. 36.6243" required>
                </div>
                <div class="col-12">
                  <label for="archivoCsvCostos" class="form-label small fw-semibold">Archivo CSV *</label>
                  <input type="file" name="archivo_csv_costos" id="archivoCsvCostos" class="form-control form-control-sm" accept=".csv,.txt" required>
                  <div class="form-text">
                    Columnas: <code>Bodega,Articulo,Descripcion,Cantidad,CostoUnitario,CostoTotal,Moneda</code> (opcional: <code>CostoUnitarioLocal,CostoTotalLocal,CostoUnitarioDolar,CostoTotalDolar</code>). Si faltan en la moneda contraria, se calculan con la tasa de cambio.
                  </div>
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center">
                  <a href="#" class="btn btn-outline-secondary btn-sm js-export-link" data-export="existencia_costos_csv">
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Descargar CSV / Plantilla
                  </a>
                  <button type="submit" class="btn btn-success btn-sm js-btn-importar">
                    <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Importar Costos
                  </button>
                </div>
              </form>
            </div>

            <div class="tab-pane fade" id="tab-lotes" role="tabpanel">
              <form method="post" action="/?r=plantillas" enctype="multipart/form-data" class="row g-3 form-carga-plantilla">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="carga_masiva_ex_lote">
                <input type="hidden" name="idNo_Referencia" class="js-id-ref-sync" value="">

                <div class="col-12">
                  <label for="archivoCsvLotes" class="form-label small fw-semibold">Archivo CSV de Lotes *</label>
                  <input type="file" name="archivo_csv_lotes" id="archivoCsvLotes" class="form-control form-control-sm" accept=".csv,.txt" required>
                  <div class="form-text">
                    Columnas: <code>Articulo,Bodega,LocalizacionNombre,Lote,Cantidad,FechaVencimiento</code> (<code>FechaVencimiento</code> en formato <code>YYYY-MM-DD</code>; obligatoria en Fármaco / lotes con vencimiento)
                  </div>
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center">
                  <a href="#" class="btn btn-outline-secondary btn-sm js-export-link" data-export="ex_lote_csv">
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Descargar CSV / Plantilla Lotes
                  </a>
                  <button type="submit" class="btn btn-success btn-sm js-btn-importar">
                    <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Importar Lotes
                  </button>
                </div>
              </form>
            </div>

            <div class="tab-pane fade" id="tab-series" role="tabpanel">
              <form method="post" action="/?r=plantillas" enctype="multipart/form-data" class="row g-3 form-carga-plantilla">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="carga_masiva_ex_serie">
                <input type="hidden" name="idNo_Referencia" class="js-id-ref-sync" value="">

                <div class="col-12">
                  <label for="archivoCsvSeries" class="form-label small fw-semibold">Archivo CSV de Series *</label>
                  <input type="file" name="archivo_csv_series" id="archivoCsvSeries" class="form-control form-control-sm" accept=".csv,.txt" required>
                  <div class="form-text">
                    Columnas: <code>Articulo,Bodega,LocalizacionNombre,Serie,Cantidad</code>
                  </div>
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center">
                  <a href="#" class="btn btn-outline-secondary btn-sm js-export-link" data-export="ex_serie_csv">
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Descargar CSV / Plantilla Series
                  </a>
                  <button type="submit" class="btn btn-success btn-sm js-btn-importar">
                    <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Importar Series
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($canCrear): ?>
  <div class="modal fade" id="modalPlantilla" tabindex="-1" aria-labelledby="modalPlantillaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <form method="post" action="/?r=plantillas" class="modal-content">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="guardar_plantilla">
        <input type="hidden" name="ModoEdicion" id="pltModoEdicion" value="0">
        <input type="hidden" name="idNo_Referencia" id="pltId" value="0">

        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modalPlantillaLabel">
            <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i><span id="modalPlantillaTitulo">Nueva Plantilla</span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-12">
            <label for="pltDesc" class="form-label small fw-semibold">Descripción (máx. 60) *</label>
            <input type="text" name="Descripcion" id="pltDesc" class="form-control form-control-sm" maxlength="60" required>
          </div>
          <div class="col-md-4">
            <label for="pltTipo" class="form-label small fw-semibold">Tipo *</label>
            <select name="Tipo" id="pltTipo" class="form-select form-select-sm" required>
              <option value="A">A · Anual</option>
              <option value="C">C · Cíclico</option>
            </select>
          </div>
          <div class="col-md-4">
            <label for="pltDivision" class="form-label small fw-semibold">División *</label>
            <select name="Division" id="pltDivision" class="form-select form-select-sm" required>
              <option value="FARMACO">FARMACO</option>
              <option value="CONSUMO">CONSUMO</option>
            </select>
          </div>
          <div class="col-md-4">
            <label for="pltEstado" class="form-label small fw-semibold">Estado *</label>
            <select name="Estado" id="pltEstado" class="form-select form-select-sm" required>
              <option value="A">A · Activa</option>
              <option value="P">P · Proceso</option>
              <option value="C">C · Cerrada</option>
            </select>
          </div>
          <div class="col-md-6">
            <label for="pltFechaInicio" class="form-label small fw-semibold">Fecha Inicio *</label>
            <input type="date" name="FechaInicio" id="pltFechaInicio" class="form-control form-control-sm" required>
          </div>
          <div class="col-md-6">
            <label for="pltFechaFinal" class="form-label small fw-semibold">Fecha Final *</label>
            <input type="date" name="FechaFinal" id="pltFechaFinal" class="form-control form-control-sm" required>
          </div>
          <div class="col-12">
            <label for="pltNota" class="form-label small fw-semibold">Nota (máx. 200)</label>
            <input type="text" name="Nota" id="pltNota" class="form-control form-control-sm" maxlength="200" placeholder="Observaciones del ejercicio de conteo...">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-save me-1" aria-hidden="true"></i>Guardar Plantilla
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
(() => {
  const hoy = new Date().toISOString().slice(0, 10);
  const selGlobal = document.getElementById('cargaIdRefGlobal');
  const alertaGuard = document.getElementById('alertaGuardCarga');
  const tcInput = document.getElementById('tasaCambioCostos');

  const validarSeleccionCarga = () => {
    const opt = selGlobal?.selectedOptions?.[0];
    const val = String(selGlobal?.value || '');
    const estado = String(opt?.dataset?.estado || '').toUpperCase();
    const division = String(opt?.dataset?.division || '').toUpperCase();
    const bloqueada = !val || estado === 'C' || !['FARMACO', 'CONSUMO'].includes(division);

    if (alertaGuard) {
      if (estado === 'C') {
        alertaGuard.textContent = 'Plantilla cerrada (C): no se permiten cargas masivas ni modificaciones.';
        alertaGuard.classList.remove('d-none');
      } else if (val && !['FARMACO', 'CONSUMO'].includes(division)) {
        alertaGuard.textContent = `División "${division || 'VACÍA'}" no válida para carga masiva (solo FARMACO o CONSUMO).`;
        alertaGuard.classList.remove('d-none');
      } else {
        alertaGuard.textContent = '';
        alertaGuard.classList.add('d-none');
      }
    }

    document.querySelectorAll('.js-btn-importar').forEach(btn => {
      btn.disabled = bloqueada;
    });

    return !bloqueada;
  };

  const syncModalPlantilla = (idVal) => {
    const val = String(idVal || '');
    document.querySelectorAll('.js-id-ref-sync').forEach(el => {
      el.value = val;
    });
    document.querySelectorAll('.js-export-link').forEach(link => {
      const exp = link.dataset.export || '';
      link.href = val
        ? `/?r=plantillas&export=${encodeURIComponent(exp)}&id=${encodeURIComponent(val)}`
        : '#';
    });
    validarSeleccionCarga();
  };

  selGlobal?.addEventListener('change', () => syncModalPlantilla(selGlobal.value));

  document.querySelectorAll('.form-carga-plantilla').forEach(form => {
    form.addEventListener('submit', (e) => {
      const val = selGlobal ? selGlobal.value : '';
      if (!val) {
        e.preventDefault();
        alert('Selecciona una plantilla de referencia antes de importar.');
        return;
      }
      syncModalPlantilla(val);
      if (!validarSeleccionCarga()) {
        e.preventDefault();
        alert('La plantilla seleccionada está cerrada o no tiene una División válida.');
        return;
      }

      const action = form.querySelector('input[name="action"]')?.value || '';
      if (action === 'carga_masiva_existencia_costos') {
        const tc = Number.parseFloat(String(tcInput?.value || '').replace(',', '.'));
        if (!Number.isFinite(tc) || tc <= 0) {
          e.preventDefault();
          alert('Ingresa una tasa de cambio (NIO/USD) mayor que cero.');
          tcInput?.focus();
        }
      }
    });
  });

  document.getElementById('btnNuevaPlantilla')?.addEventListener('click', () => {
    document.getElementById('pltModoEdicion').value = '0';
    document.getElementById('pltId').value = '0';
    document.getElementById('modalPlantillaTitulo').textContent = 'Nueva Plantilla';
    document.getElementById('pltDesc').value = '';
    document.getElementById('pltTipo').value = 'A';
    document.getElementById('pltDivision').value = 'FARMACO';
    document.getElementById('pltEstado').value = 'P';
    document.getElementById('pltFechaInicio').value = hoy;
    document.getElementById('pltFechaFinal').value = hoy;
    document.getElementById('pltNota').value = '';
  });

  document.querySelectorAll('.btn-editar-plantilla').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('pltModoEdicion').value = '1';
      document.getElementById('pltId').value = btn.dataset.id || '0';
      document.getElementById('modalPlantillaTitulo').textContent = 'Editar Plantilla #' + (btn.dataset.id || '');
      document.getElementById('pltDesc').value = btn.dataset.desc || '';
      document.getElementById('pltTipo').value = btn.dataset.tipo || 'A';
      document.getElementById('pltDivision').value = btn.dataset.division || 'CONSUMO';
      document.getElementById('pltEstado').value = btn.dataset.estado || 'P';
      document.getElementById('pltFechaInicio').value = btn.dataset.fini || hoy;
      document.getElementById('pltFechaFinal').value = btn.dataset.ffin || hoy;
      document.getElementById('pltNota').value = btn.dataset.nota || '';
    });
  });

  document.querySelectorAll('.btn-cargar-costos').forEach(btn => {
    btn.addEventListener('click', () => {
      const idVal = btn.dataset.id || '';
      if (selGlobal && idVal) {
        selGlobal.value = idVal;
      }
      syncModalPlantilla(idVal);
    });
  });
})();
</script>