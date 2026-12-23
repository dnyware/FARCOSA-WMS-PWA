<?php
declare(strict_types=1);

/**
 * @var string $csrfToken
 * @var ?string $flashOk
 * @var ?string $flashErr
 * @var string $filtroBuscar
 * @var string $filtroTipo
 * @var string $filtroEstado
 * @var string $filtroBodUbic
 * @var string $filtroRack
 * @var list<array<string, mixed>> $bodegas
 * @var list<array<string, mixed>> $ubicaciones
 * @var list<array<string, mixed>> $todasBodegas
 * @var bool $openModalUbicaciones
 * @var string $bodegaActivaModal
 */

$csrfToken            = isset($csrfToken) ? (string) $csrfToken : '';
$flashOk              = $flashOk ?? null;
$flashErr             = $flashErr ?? null;
$filtroBuscar         = (string) ($filtroBuscar ?? '');
$filtroTipo           = (string) ($filtroTipo ?? '');
$filtroEstado         = (string) ($filtroEstado ?? 'todos');
$filtroBodUbic        = (string) ($filtroBodUbic ?? '');
$filtroRack           = (string) ($filtroRack ?? '');
$bodegas              = is_array($bodegas ?? null) ? $bodegas : [];
$ubicaciones          = is_array($ubicaciones ?? null) ? $ubicaciones : [];
$todasBodegas         = is_array($todasBodegas ?? null) ? $todasBodegas : [];
$openModalUbicaciones = (bool) ($openModalUbicaciones ?? false);
$bodegaActivaModal    = (string) ($bodegaActivaModal ?? '');

$canCrearBod    = Auth::can('BODEGAS.CREAR');
$canEstadoBod   = Auth::can('BODEGAS.ESTADO');
$canCrearUbic   = Auth::can('UBICACIONES.CREAR');
$canEstadoUbic  = Auth::can('UBICACIONES.ESTADO');
$canImportUbic  = Auth::can('UBICACIONES.IMPORTAR');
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
      <h4 class="mb-0 fw-bold">Bodegas y Ubicaciones</h4>
      <div class="text-muted small">
        <span class="wms-pill-code me-1">BODEGAS</span>
        Catálogo de bodegas y gestión de ubicaciones por Rack
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php if ($canCrearBod): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalBodega" id="btnNuevaBodega">
          <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva Bodega
        </button>
      <?php endif; ?>
      <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalUbicaciones" id="btnAbrirPopupUbicaciones">
        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Gestionar Ubicaciones
      </button>
      <a href="/?r=bodegas&template=ubicaciones_csv" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-download me-1" aria-hidden="true"></i>Plantilla Ubicaciones CSV
      </a>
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

<div class="wms-card p-3 p-md-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="fw-semibold">
      <i class="bi bi-building me-1" aria-hidden="true"></i>Sección 1 · Bodegas
    </div>
    <form method="get" action="/" class="d-flex flex-wrap gap-2 align-items-center">
      <input type="hidden" name="r" value="bodegas">
      <label for="bodFiltroQ" class="visually-hidden">Buscar bodega</label>
      <input id="bodFiltroQ" type="text" name="q" class="form-control form-control-sm" style="width:180px;" value="<?= htmlspecialchars($filtroBuscar, ENT_QUOTES, 'UTF-8') ?>" placeholder="Código o nombre...">
      <label for="bodFiltroTipo" class="visually-hidden">Tipo de bodega</label>
      <input id="bodFiltroTipo" type="text" name="tipo" class="form-control form-control-sm text-uppercase" style="width:130px;" value="<?= htmlspecialchars($filtroTipo, ENT_QUOTES, 'UTF-8') ?>" placeholder="Tipo...">
      <label for="bodFiltroEstado" class="visually-hidden">Estado de bodega</label>
      <select id="bodFiltroEstado" name="estado" class="form-select form-select-sm" style="width:130px;">
        <option value="todos" <?= $filtroEstado === 'todos' ? 'selected' : '' ?>>Todos</option>
        <option value="activos" <?= $filtroEstado === 'activos' ? 'selected' : '' ?>>Activos</option>
        <option value="inactivos" <?= $filtroEstado === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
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
          <th>BODEGA</th>
          <th>NOMBRE</th>
          <th>TIPO</th>
          <th>UBICACIONES</th>
          <th>ESTADO</th>
          <th class="text-end">ACCIONES</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($bodegas)): ?>
          <tr>
            <td colspan="6" class="text-center text-muted py-4">No hay bodegas registradas.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($bodegas as $b): ?>
            <?php
              $codBod = (string) ($b['Bodega'] ?? '');
              $activo = (int) ($b['Activo'] ?? 0) === 1;
              $totUb  = (int) ($b['TotalUbicaciones'] ?? 0);
              $actUb  = (int) ($b['UbicacionesActivas'] ?? 0);
              $accionEstado = $activo ? 'Inactivar' : 'Activar';
            ?>
            <tr>
              <td><span class="wms-pill-code"><?= htmlspecialchars($codBod, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td class="fw-semibold"><?= htmlspecialchars((string) ($b['Nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small"><?= htmlspecialchars((string) ($b['TipoBodega'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small">
                <span class="badge text-bg-light border text-dark"><?= $actUb ?> / <?= $totUb ?></span>
              </td>
              <td>
                <?php if ($activo): ?>
                  <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle px-2 py-1">Activo</span>
                <?php else: ?>
                  <span class="badge rounded-pill text-bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Inactivo</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <button
                  type="button"
                  class="btn btn-outline-dark wms-action-btn btn-ubicaciones-bodega me-1"
                  title="Ubicaciones"
                  aria-label="Ubicaciones"
                  data-bs-toggle="modal"
                  data-bs-target="#modalUbicaciones"
                  data-bodega="<?= htmlspecialchars($codBod, ENT_QUOTES, 'UTF-8') ?>"
                  data-nombre="<?= htmlspecialchars((string) ($b['Nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                >
                  <i class="bi bi-geo-alt" role="img" aria-label="Ubicaciones"></i>
                </button>

                <?php if ($canCrearBod): ?>
                  <button
                    type="button"
                    class="btn btn-outline-primary wms-action-btn btn-editar-bodega me-1"
                    title="Editar"
                    aria-label="Editar"
                    data-bs-toggle="modal"
                    data-bs-target="#modalBodega"
                    data-bodega="<?= htmlspecialchars($codBod, ENT_QUOTES, 'UTF-8') ?>"
                    data-nombre="<?= htmlspecialchars((string) ($b['Nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-tipo="<?= htmlspecialchars((string) ($b['TipoBodega'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-activo="<?= $activo ? '1' : '0' ?>"
                  >
                    <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
                  </button>
                <?php endif; ?>

                <?php if ($canEstadoBod): ?>
                  <form method="post" action="/?r=bodegas" class="d-inline" onsubmit="return confirm('¿<?= $accionEstado ?> esta bodega?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_bodega">
                    <input type="hidden" name="Bodega" value="<?= htmlspecialchars($codBod, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="Activo" value="<?= $activo ? '0' : '1' ?>">
                    <button
                      type="submit"
                      class="wms-switch-btn <?= $activo ? '' : 'is-off' ?>"
                      title="<?= $accionEstado ?>"
                      aria-label="<?= $accionEstado ?>"
                    >
                      <i class="bi <?= $activo ? 'bi-toggle-on' : 'bi-toggle-off' ?> fs-5" role="img" aria-label="<?= $accionEstado ?>"></i>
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

<div class="wms-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="fw-semibold">
      <i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Sección 2 · Ubicaciones (Bodega + Rack)
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <form method="get" action="/" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="r" value="bodegas">
        <label for="bodUbicFiltro" class="visually-hidden">Filtrar por bodega</label>
        <select id="bodUbicFiltro" name="bod_ubic" class="form-select form-select-sm" style="width:180px;">
          <option value="">Todas las bodegas</option>
          <?php foreach ($todasBodegas as $tb): ?>
            <?php $tbCod = (string) ($tb['Bodega'] ?? ''); ?>
            <option value="<?= htmlspecialchars($tbCod, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroBodUbic === $tbCod ? 'selected' : '' ?>>
              <?= htmlspecialchars($tbCod . ' — ' . (string) ($tb['Nombre'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
        <label for="rackFiltro" class="visually-hidden">Filtrar por rack</label>
        <input id="rackFiltro" type="text" name="rack" class="form-control form-control-sm text-uppercase" style="width:160px;" value="<?= htmlspecialchars($filtroRack, ENT_QUOTES, 'UTF-8') ?>" placeholder="Rack...">
        <button type="submit" class="btn btn-dark btn-sm">
          <i class="bi bi-search me-1" aria-hidden="true"></i>Buscar
        </button>
      </form>
      <?php if ($canCrearUbic): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalUbicaciones" id="btnNuevaUbicacionSeccion">
          <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva Ubicación
        </button>
      <?php endif; ?>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle wms-table mb-0">
      <thead>
        <tr>
          <th>BODEGA</th>
          <th>UBICACIÓN</th>
          <th>RACK</th>
          <th>ESTADO</th>
          <th class="text-end">ACCIONES</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($ubicaciones)): ?>
          <tr>
            <td colspan="5" class="text-center text-muted py-3">No hay ubicaciones para el filtro actual.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($ubicaciones as $ub): ?>
            <?php
              $ubBod = (string) ($ub['Bodega'] ?? '');
              $ubLoc = (string) ($ub['LocalizacionNombre'] ?? '');
              $ubRack = (string) ($ub['Rack'] ?? '');
              $actUbRow = (int) ($ub['Activa'] ?? 0) === 1;
              $lblAccRow = $actUbRow ? 'Inactivar' : 'Activar';
            ?>
            <tr>
              <td><span class="wms-pill-code"><?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td class="fw-bold"><?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small"><?= htmlspecialchars($ubRack !== '' ? $ubRack : '—', ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($actUbRow): ?>
                  <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle px-2 py-1">Activa</span>
                <?php else: ?>
                  <span class="badge rounded-pill text-bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Inactiva</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <?php if ($canCrearUbic): ?>
                  <button
                    type="button"
                    class="btn btn-outline-primary wms-action-btn btn-editar-ubic-seccion me-1"
                    title="Editar"
                    aria-label="Editar"
                    data-bs-toggle="modal"
                    data-bs-target="#modalUbicaciones"
                    data-bodega="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>"
                    data-loc="<?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?>"
                    data-rack="<?= htmlspecialchars($ubRack, ENT_QUOTES, 'UTF-8') ?>"
                    data-activa="<?= $actUbRow ? '1' : '0' ?>"
                  >
                    <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
                  </button>
                <?php endif; ?>
                <?php if ($canEstadoUbic): ?>
                  <form method="post" action="/?r=bodegas" class="d-inline" onsubmit="return confirm('¿<?= $lblAccRow ?> esta ubicación?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_ubicacion">
                    <input type="hidden" name="Bodega" value="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="BodegaModal" value="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="LocalizacionNombre" value="<?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="Activa" value="<?= $actUbRow ? '0' : '1' ?>">
                    <button
                      type="submit"
                      class="wms-switch-btn <?= $actUbRow ? '' : 'is-off' ?>"
                      title="<?= $lblAccRow ?>"
                      aria-label="<?= $lblAccRow ?>"
                    >
                      <i class="bi <?= $actUbRow ? 'bi-toggle-on' : 'bi-toggle-off' ?> fs-5" role="img" aria-label="<?= $lblAccRow ?>"></i>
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

<?php if ($canCrearBod): ?>
  <div class="modal fade" id="modalBodega" tabindex="-1" aria-labelledby="modalBodegaLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="post" action="/?r=bodegas" class="modal-content">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="guardar_bodega">
        <input type="hidden" name="ModoEdicion" id="bodModoEdicion" value="0">

        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modalBodegaLabel">
            <i class="bi bi-building me-1" aria-hidden="true"></i><span id="modalBodegaTitulo">Nueva Bodega</span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-4">
            <label for="bodCodigo" class="form-label small fw-semibold">Código (4) *</label>
            <input type="text" name="Bodega" id="bodCodigo" class="form-control form-control-sm text-uppercase" maxlength="4" required>
          </div>
          <div class="col-md-8">
            <label for="bodTipo" class="form-label small fw-semibold">Tipo Bodega *</label>
            <input type="text" name="TipoBodega" id="bodTipo" class="form-control form-control-sm text-uppercase" maxlength="15" value="GENERAL" required>
          </div>
          <div class="col-12">
            <label for="bodNombre" class="form-label small fw-semibold">Nombre *</label>
            <input type="text" name="Nombre" id="bodNombre" class="form-control form-control-sm" maxlength="80" required>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="Activo" id="bodActivo" value="1" checked>
              <label class="form-check-label small" for="bodActivo">Activa</label>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-save me-1" aria-hidden="true"></i>Guardar Bodega
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="modal fade" id="modalUbicaciones" tabindex="-1" aria-labelledby="modalUbicacionesLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalUbicacionesLabel">
          <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Ubicaciones por Bodega y Rack
          <span class="ms-2 wms-pill-code" id="lblBodModal"><?= htmlspecialchars($bodegaActivaModal !== '' ? $bodegaActivaModal : 'TODAS', ENT_QUOTES, 'UTF-8') ?></span>
          <span class="badge text-bg-warning text-dark ms-2 d-none" id="badgeModoEdicionUbic">Editando</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <?php if ($canCrearUbic): ?>
          <form method="post" action="/?r=bodegas" id="formUbicacion" class="row g-2 align-items-end border rounded p-3 mb-3 bg-light">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="guardar_ubicacion">
            <input type="hidden" name="ModoEdicionUbic" id="ubicModoEdicion" value="0">
            <input type="hidden" name="LocalizacionOriginal" id="ubicOriginalHidden" value="">
            <input type="hidden" name="Bodega" id="ubicBodegaHidden" value="">
            <input type="hidden" name="BodegaModal" id="ubicBodegaModalHidden" value="">

            <div class="col-6 col-md-2">
              <label for="ubicBodega" class="form-label small fw-semibold mb-1">Bodega *</label>
              <select id="ubicBodega" class="form-select form-select-sm" required>
                <?php foreach ($todasBodegas as $tb): ?>
                  <?php $tbCod = (string) ($tb['Bodega'] ?? ''); ?>
                  <option value="<?= htmlspecialchars($tbCod, ENT_QUOTES, 'UTF-8') ?>" <?= $bodegaActivaModal === $tbCod ? 'selected' : '' ?>>
                    <?= htmlspecialchars($tbCod, ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 col-md-3">
              <label for="ubicNombre" class="form-label small fw-semibold mb-1">Ubicación *</label>
              <input type="text" name="LocalizacionNombre" id="ubicNombre" class="form-control form-control-sm text-uppercase" maxlength="12" placeholder="EJ. PAME" required>
            </div>
            <div class="col-6 col-md-2">
              <label for="ubicRack" class="form-label small fw-semibold mb-1">Rack</label>
              <input type="text" name="Rack" id="ubicRack" class="form-control form-control-sm text-uppercase" maxlength="15" placeholder="EJ. RACK-A1">
            </div>
            <div class="col-6 col-md-2">
              <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="Activa" id="ubicActiva" value="1" checked>
                <label class="form-check-label small" for="ubicActiva">Activa</label>
              </div>
            </div>
            <div class="col-12 col-md-3 d-flex gap-1">
              <button type="submit" class="btn btn-primary btn-sm flex-grow-1" id="btnGuardarUbicacion">
                <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Guardar
              </button>
              <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btnCancelarEdicionUbic" title="Cancelar edición" aria-label="Cancelar edición">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </form>
        <?php endif; ?>

        <?php if ($canImportUbic): ?>
          <form method="post" action="/?r=bodegas&modal_ubic=1" id="formCsvUbicaciones" enctype="multipart/form-data" class="row g-2 align-items-end border rounded p-3 mb-3">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="carga_masiva_ubicaciones">
            <div class="col-6 col-md-2">
              <label for="ubicCsvBodega" class="form-label small fw-semibold mb-1">Bodega defecto</label>
              <input type="text" name="BodegaDefault" id="ubicCsvBodega" class="form-control form-control-sm text-uppercase" maxlength="4" value="<?= htmlspecialchars($bodegaActivaModal, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-6 col-md-5">
              <label for="archivoCsvUbic" class="form-label small fw-semibold mb-1">CSV (BODEGA, LOCALIZACIONNOMBRE, RACK, ACTIVA)</label>
              <input id="archivoCsvUbic" type="file" name="archivo_csv_ubic" class="form-control form-control-sm" accept=".csv,.txt" required>
            </div>
            <div class="col-6 col-md-3">
              <div class="form-check small mt-3">
                <input class="form-check-input" type="checkbox" name="ActualizarExistentes" value="1" id="chkUbicUpdate">
                <label class="form-check-label" for="chkUbicUpdate">Actualizar existentes</label>
              </div>
            </div>
            <div class="col-6 col-md-2 d-grid">
              <button type="submit" class="btn btn-success btn-sm">
                <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Importar CSV
              </button>
            </div>
          </form>
        <?php endif; ?>

        <div class="table-responsive" style="max-height:340px;overflow-y:auto;">
          <table class="table table-sm table-hover align-middle wms-table mb-0" id="tablaModalUbicaciones">
            <thead>
              <tr>
                <th>BODEGA</th>
                <th>UBICACIÓN</th>
                <th>RACK</th>
                <th>ESTADO</th>
                <th class="text-end">ACCIONES</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ubicaciones as $ub): ?>
                <?php
                  $ubBod = (string) ($ub['Bodega'] ?? '');
                  $ubLoc = (string) ($ub['LocalizacionNombre'] ?? '');
                  $ubRack = (string) ($ub['Rack'] ?? '');
                  $ubAct = (int) ($ub['Activa'] ?? 0) === 1;
                  $lblAcc = $ubAct ? 'Inactivar' : 'Activar';
                ?>
                <tr data-bodega="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>">
                  <td><span class="wms-pill-code"><?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="fw-bold"><?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="small"><?= htmlspecialchars($ubRack !== '' ? $ubRack : '—', ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <?php if ($ubAct): ?>
                      <span class="badge text-bg-success">Activa</span>
                    <?php else: ?>
                      <span class="badge text-bg-secondary">Inactiva</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <?php if ($canCrearUbic): ?>
                      <button
                        type="button"
                        class="btn btn-outline-primary wms-action-btn btn-editar-ubic me-1"
                        title="Editar"
                        aria-label="Editar"
                        data-bodega="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>"
                        data-loc="<?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?>"
                        data-rack="<?= htmlspecialchars($ubRack, ENT_QUOTES, 'UTF-8') ?>"
                        data-activa="<?= $ubAct ? '1' : '0' ?>"
                      >
                        <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
                      </button>
                    <?php endif; ?>
                    <?php if ($canEstadoUbic): ?>
                      <form method="post" action="/?r=bodegas" class="d-inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="toggle_ubicacion">
                        <input type="hidden" name="Bodega" value="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="BodegaModal" value="<?= htmlspecialchars($ubBod, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="LocalizacionNombre" value="<?= htmlspecialchars($ubLoc, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="Activa" value="<?= $ubAct ? '0' : '1' ?>">
                        <button
                          type="submit"
                          class="wms-switch-btn <?= $ubAct ? '' : 'is-off' ?>"
                          title="<?= $lblAcc ?>"
                          aria-label="<?= $lblAcc ?>"
                        >
                          <i class="bi <?= $ubAct ? 'bi-toggle-on' : 'bi-toggle-off' ?> fs-5" role="img" aria-label="<?= $lblAcc ?>"></i>
                        </button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(() => {
  const modalUbicEl = document.getElementById('modalUbicaciones');

  const getModalUbic = () => {
    if (!modalUbicEl || !window.bootstrap) return null;
    return bootstrap.Modal.getOrCreateInstance(modalUbicEl);
  };

  const filterModalByBodega = (bod) => {
    const lbl = document.getElementById('lblBodModal');
    if (lbl) lbl.textContent = bod || 'TODAS';
    const csvBod = document.getElementById('ubicCsvBodega');
    if (csvBod) csvBod.value = bod;

    document.querySelectorAll('#tablaModalUbicaciones tbody tr').forEach(tr => {
      const rowBod = tr.dataset.bodega || '';
      tr.style.display = (!bod || rowBod === bod) ? '' : 'none';
    });
  };

  const syncBodegaHidden = () => {
    const sel = document.getElementById('ubicBodega');
    const hid = document.getElementById('ubicBodegaHidden');
    const hidMod = document.getElementById('ubicBodegaModalHidden');
    const val = sel?.value || hid?.value || '';
    if (hid) hid.value = val;
    if (hidMod) hidMod.value = val;
  };

  const aplicarEstadoFormularioUbicacion = ({ bod = '', loc = '', rack = '', activa = '1', edit = false }) => {
    const modo = document.getElementById('ubicModoEdicion');
    if (modo) modo.value = edit ? '1' : '0';

    const orig = document.getElementById('ubicOriginalHidden');
    if (orig) orig.value = edit ? loc : '';

    const sel = document.getElementById('ubicBodega');
    const hid = document.getElementById('ubicBodegaHidden');
    const hidMod = document.getElementById('ubicBodegaModalHidden');
    const chosenBod = bod || (sel?.options[0]?.value ?? '');
    if (sel) {
      sel.value = chosenBod;
      sel.disabled = edit;
    }
    if (hid) hid.value = chosenBod;
    if (hidMod) hidMod.value = chosenBod;

    const inpLoc = document.getElementById('ubicNombre');
    if (inpLoc) {
      inpLoc.readOnly = false;
      inpLoc.value = loc;
    }

    const inpRack = document.getElementById('ubicRack');
    if (inpRack) inpRack.value = rack;

    const chkAct = document.getElementById('ubicActiva');
    if (chkAct) chkAct.checked = activa === '1';

    const formCsv = document.getElementById('formCsvUbicaciones');
    if (formCsv) formCsv.classList.toggle('d-none', edit);

    const badge = document.getElementById('badgeModoEdicionUbic');
    const btnCancel = document.getElementById('btnCancelarEdicionUbic');
    const btnSave = document.getElementById('btnGuardarUbicacion');
    if (badge) badge.classList.toggle('d-none', !edit);
    if (btnCancel) btnCancel.classList.toggle('d-none', !edit);
    if (btnSave) btnSave.innerHTML = edit
      ? '<i class="bi bi-check2 me-1" aria-hidden="true"></i>Actualizar'
      : '<i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Guardar';

    filterModalByBodega(edit ? chosenBod : bod);
  };

  document.getElementById('ubicBodega')?.addEventListener('change', syncBodegaHidden);
  document.getElementById('formUbicacion')?.addEventListener('submit', () => {
    syncBodegaHidden();
    const sel = document.getElementById('ubicBodega');
    if (sel) sel.disabled = false;
  });

  document.getElementById('btnCancelarEdicionUbic')?.addEventListener('click', () => {
    const hid = document.getElementById('ubicBodegaHidden');
    aplicarEstadoFormularioUbicacion({ bod: hid?.value || '', loc: '', rack: '', activa: '1', edit: false });
  });

  document.getElementById('btnAbrirPopupUbicaciones')?.addEventListener('click', () => {
    aplicarEstadoFormularioUbicacion({ bod: '', loc: '', rack: '', activa: '1', edit: false });
  });

  document.getElementById('btnNuevaUbicacionSeccion')?.addEventListener('click', () => {
    const bodFiltro = document.getElementById('bodUbicFiltro')?.value || '';
    aplicarEstadoFormularioUbicacion({ bod: bodFiltro, loc: '', rack: '', activa: '1', edit: false });
  });

  document.querySelectorAll('.btn-ubicaciones-bodega').forEach(btn => {
    btn.addEventListener('click', () => {
      aplicarEstadoFormularioUbicacion({
        bod: btn.dataset.bodega || '',
        loc: '',
        rack: '',
        activa: '1',
        edit: false
      });
    });
  });

  document.querySelectorAll('.btn-editar-ubic-seccion').forEach(btn => {
    btn.addEventListener('click', () => {
      aplicarEstadoFormularioUbicacion({
        bod: btn.dataset.bodega || '',
        loc: btn.dataset.loc || '',
        rack: btn.dataset.rack || '',
        activa: btn.dataset.activa || '1',
        edit: true
      });
    });
  });

  document.querySelectorAll('.btn-editar-ubic').forEach(btn => {
    btn.addEventListener('click', () => {
      aplicarEstadoFormularioUbicacion({
        bod: btn.dataset.bodega || '',
        loc: btn.dataset.loc || '',
        rack: btn.dataset.rack || '',
        activa: btn.dataset.activa || '1',
        edit: true
      });
      getModalUbic()?.show();
    });
  });

  document.getElementById('btnNuevaBodega')?.addEventListener('click', () => {
    document.getElementById('bodModoEdicion').value = '0';
    document.getElementById('modalBodegaTitulo').textContent = 'Nueva Bodega';
    const cod = document.getElementById('bodCodigo');
    cod.readOnly = false;
    cod.value = '';
    document.getElementById('bodTipo').value = 'GENERAL';
    document.getElementById('bodNombre').value = '';
    document.getElementById('bodActivo').checked = true;
  });

  document.querySelectorAll('.btn-editar-bodega').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('bodModoEdicion').value = '1';
      document.getElementById('modalBodegaTitulo').textContent = 'Editar Bodega';
      const cod = document.getElementById('bodCodigo');
      cod.readOnly = true;
      cod.value = btn.dataset.bodega || '';
      document.getElementById('bodTipo').value = btn.dataset.tipo || 'GENERAL';
      document.getElementById('bodNombre').value = btn.dataset.nombre || '';
      document.getElementById('bodActivo').checked = btn.dataset.activo === '1';
    });
  });

  syncBodegaHidden();

  <?php if ($openModalUbicaciones && $flashErr !== null): ?>
    filterModalByBodega(<?= json_encode($bodegaActivaModal) ?>);
    window.addEventListener('DOMContentLoaded', () => getModalUbic()?.show());
    if (document.readyState !== 'loading') getModalUbic()?.show();
  <?php endif; ?>
})();
</script>