<?php
declare(strict_types=1);

/**
 * @var string $csrfToken
 * @var ?string $flashOk
 * @var ?string $flashErr
 * @var ?array{insertados:int,actualizados:int,omitidos:int,errores:list<string>} $importReport
 * @var bool $openBulk
 * @var string $filtroEstado
 * @var string $filtroBuscar
 * @var string $filtroTipo
 * @var string $filtroProveedor
 * @var string $filtroCategoria
 * @var string $filtroDivision
 * @var int $limit
 * @var int $totalRegistros
 * @var list<array<string, mixed>> $articulos
 */

$csrfToken       = isset($csrfToken) ? (string) $csrfToken : '';
$flashOk         = $flashOk ?? null;
$flashErr        = $flashErr ?? null;
$importReport    = $importReport ?? null;
$openBulk        = (bool) ($openBulk ?? false);
$filtroEstado    = (string) ($filtroEstado ?? 'todos');
$filtroBuscar    = (string) ($filtroBuscar ?? '');
$filtroTipo      = (string) ($filtroTipo ?? '');
$filtroProveedor = (string) ($filtroProveedor ?? '');
$filtroCategoria = (string) ($filtroCategoria ?? '');
$filtroDivision  = (string) ($filtroDivision ?? '');
$limit           = (int) ($limit ?? 25);
$totalRegistros  = (int) ($totalRegistros ?? 0);
$articulos       = is_array($articulos ?? null) ? $articulos : [];

$canCrear    = Auth::can('ARTICULOS.CREAR');
$canImportar = Auth::can('ARTICULOS.IMPORTAR');
$canEstado   = Auth::can('ARTICULOS.ESTADO');
?>

<style>
  .wms-template-code {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.78rem;
    color: #b02a5b;
    background: #fdf2f7;
    padding: 2px 6px;
    border-radius: 5px;
  }
  .wms-table thead th {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #334155;
    border-bottom: 1px solid #cbd5e1;
    white-space: nowrap;
  }
  .wms-col-filter {
    font-size: 0.78rem;
    padding: 4px 8px;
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
      <h4 class="mb-0 fw-bold">Catálogo de Artículos</h4>
      <div class="text-muted small">
        <span class="wms-pill-code me-1">ARTICULOS</span>
        Maestro de artículos, división, proveedor, categoría y carga masiva CSV
      </div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <?php if ($canCrear): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalArticulo" id="btnNuevoArticulo">
          <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo Artículo
        </button>
      <?php endif; ?>

      <?php if ($canImportar): ?>
        <button
          type="button"
          class="btn btn-success btn-sm"
          id="btnToggleCargaMasiva"
          data-bs-toggle="collapse"
          data-bs-target="#panelCargaMasiva"
          aria-expanded="<?= $openBulk ? 'true' : 'false' ?>"
          aria-controls="panelCargaMasiva"
        >
          <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>
          <span id="lblToggleCargaMasiva"><?= $openBulk ? 'Ocultar Carga Masiva' : 'Carga Masiva' ?></span>
        </button>
      <?php endif; ?>

      <a href="/?r=articulos&template=csv" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-download me-1" aria-hidden="true"></i>Plantilla CSV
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

<?php if (is_array($importReport)): ?>
  <div class="wms-card p-3 mb-3">
    <div class="d-flex flex-wrap gap-3 small fw-semibold">
      <span class="text-success"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Insertados: <?= (int) $importReport['insertados'] ?></span>
      <span class="text-primary"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Actualizados: <?= (int) $importReport['actualizados'] ?></span>
      <span class="text-secondary"><i class="bi bi-skip-forward me-1" aria-hidden="true"></i>Omitidos: <?= (int) $importReport['omitidos'] ?></span>
    </div>
    <?php if (!empty($importReport['errores'])): ?>
      <ul class="mb-0 mt-2 small text-danger">
        <?php foreach ($importReport['errores'] as $errLine): ?>
          <li><?= htmlspecialchars((string) $errLine, ENT_QUOTES, 'UTF-8') ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($canImportar): ?>
  <div class="collapse <?= $openBulk ? 'show' : '' ?> mb-3" id="panelCargaMasiva">
    <div class="wms-card p-3 p-md-4">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <div>
          <div class="fw-semibold text-success">
            <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Carga Masiva de Artículos (CSV)
          </div>
          <div class="small mt-1">
            Estructura de plantilla:
            <span class="wms-template-code">ARTICULO | DESCRIPCION | UM | TIPOPRODUCTO | PROVEEDOR | CATEGORIA | DIVISION | LOTE | SERIE | ACTIVO</span>
          </div>
        </div>
        <button type="button" class="btn-close" id="btnCerrarCargaMasiva" aria-label="Cerrar carga masiva"></button>
      </div>

      <form method="post" action="/?r=articulos&bulk=1" enctype="multipart/form-data" class="row g-3 align-items-end mt-1">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="carga_masiva_csv">

        <div class="col-6 col-md-2">
          <label class="form-label small fw-semibold mb-1">UM (defecto) *</label>
          <input type="text" name="UMDefault" class="form-control form-control-sm text-uppercase fw-bold" maxlength="20" value="UND" required>
        </div>

        <div class="col-6 col-md-3">
          <label class="form-label small fw-semibold mb-1">Tipo Producto (defecto) *</label>
          <input type="text" name="TipoProductoDefault" class="form-control form-control-sm text-uppercase" maxlength="30" value="ESTANDAR" required>
        </div>

        <div class="col-12 col-md-7">
          <label class="form-label small fw-semibold mb-1">Archivo CSV de Artículos *</label>
          <input type="file" name="archivo_csv" class="form-control form-control-sm" accept=".csv,.txt" required>
        </div>

        <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1">
          <div class="form-check small mb-0">
            <input class="form-check-input" type="checkbox" name="ActualizarExistentes" value="1" id="chkActualizarExistentes">
            <label class="form-check-label" for="chkActualizarExistentes">
              Actualizar artículos existentes si coincide el código
            </label>
          </div>
          <button type="submit" class="btn btn-success btn-sm px-3">
            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>Procesar Carga Masiva de Artículos
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="wms-card p-3 mb-3">
  <form method="get" action="/" class="row g-2 align-items-end">
    <input type="hidden" name="r" value="articulos">
    <div class="col-12 col-md-3">
      <label class="form-label small fw-semibold mb-1">Buscar (Código / Descripción)</label>
      <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($filtroBuscar, ENT_QUOTES, 'UTF-8') ?>" placeholder="EJ. ART-001...">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">División</label>
      <input type="text" name="division" class="form-control form-control-sm" value="<?= htmlspecialchars($filtroDivision, ENT_QUOTES, 'UTF-8') ?>" placeholder="Farmaco, Consumo...">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">Proveedor</label>
      <input type="text" name="proveedor" class="form-control form-control-sm" value="<?= htmlspecialchars($filtroProveedor, ENT_QUOTES, 'UTF-8') ?>" placeholder="Makita, SAGA...">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">Categoría</label>
      <input type="text" name="categoria" class="form-control form-control-sm" value="<?= htmlspecialchars($filtroCategoria, ENT_QUOTES, 'UTF-8') ?>" placeholder="Vitaminas, Cocinas...">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1">Tipo Producto</label>
      <input type="text" name="tipo" class="form-control form-control-sm text-uppercase" value="<?= htmlspecialchars($filtroTipo, ENT_QUOTES, 'UTF-8') ?>" placeholder="FARMA, CONSUMO...">
    </div>
    <div class="col-6 col-md-1">
      <label class="form-label small fw-semibold mb-1">Estado</label>
      <select name="estado" class="form-select form-select-sm">
        <option value="todos" <?= $filtroEstado === 'todos' ? 'selected' : '' ?>>Todos</option>
        <option value="activos" <?= $filtroEstado === 'activos' ? 'selected' : '' ?>>Activos</option>
        <option value="inactivos" <?= $filtroEstado === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
      </select>
    </div>
    <div class="col-12 d-flex justify-content-end">
      <button type="submit" class="btn btn-dark btn-sm px-3">
        <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filtrar
      </button>
    </div>
  </form>
</div>

<div class="wms-card p-3">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <div class="fw-semibold">
      <i class="bi bi-table me-1" aria-hidden="true"></i>Registros de Artículos
    </div>
    <div class="d-flex align-items-center gap-3 small text-muted">
      <form method="get" action="/" class="d-flex align-items-center gap-1">
        <input type="hidden" name="r" value="articulos">
        <input type="hidden" name="q" value="<?= htmlspecialchars($filtroBuscar, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="division" value="<?= htmlspecialchars($filtroDivision, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="proveedor" value="<?= htmlspecialchars($filtroProveedor, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="categoria" value="<?= htmlspecialchars($filtroCategoria, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tipo" value="<?= htmlspecialchars($filtroTipo, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="estado" value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>">
        <span>Mostrar:</span>
        <select name="limit" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
          <?php foreach ([10, 25, 50, 100, 250] as $n): ?>
            <option value="<?= $n ?>" <?= $limit === $n ? 'selected' : '' ?>><?= $n ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <span>Total registros: <strong><?= $totalRegistros ?></strong></span>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle wms-table mb-2" id="tablaArticulos">
      <thead>
        <tr>
          <th>DIVISIÓN</th>
          <th>CÓDIGO</th>
          <th>DESCRIPCIÓN</th>
          <th>PROVEEDOR</th>
          <th>CATEGORÍA</th>
          <th>TIPO</th>
          <th>CONTROLES</th>
          <th>ESTADO</th>
          <th class="text-end">ACCIONES</th>
        </tr>
        <tr class="bg-light">
          <th><input type="text" class="form-control wms-col-filter" data-col="0" placeholder="División..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="1" placeholder="Código..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="2" placeholder="Descripción..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="3" placeholder="Proveedor..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="4" placeholder="Categoría..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="5" placeholder="Tipo..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="6" placeholder="Lote/Serie/UM..."></th>
          <th><input type="text" class="form-control wms-col-filter" data-col="7" placeholder="Estado..."></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($articulos)): ?>
          <tr>
            <td colspan="9" class="text-center text-muted py-4">
              <i class="bi bi-inbox me-1" aria-hidden="true"></i>No hay artículos registrados con los filtros actuales.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($articulos as $row): ?>
            <?php
              $activo = (int) ($row['Activo'] ?? 0) === 1;
              $lote   = (int) ($row['RequiereLote'] ?? 0) === 1;
              $serie  = (int) ($row['RequiereSerie'] ?? 0) === 1;
              $artCod = (string) ($row['Articulo'] ?? '');
              $umCod  = (string) ($row['UM'] ?? 'UND');
              $accionEstadoLabel = $activo ? 'Inactivar' : 'Activar';
            ?>
            <tr>
              <td class="small"><?= htmlspecialchars((string) ($row['Division'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="wms-pill-code"><?= htmlspecialchars($artCod, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><?= htmlspecialchars((string) ($row['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small"><?= htmlspecialchars((string) ($row['Proveedor'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small"><?= htmlspecialchars((string) ($row['Categoria'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small"><?= htmlspecialchars((string) ($row['TipoProducto'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small text-nowrap">
                <span class="badge text-bg-light border text-dark me-1"><?= htmlspecialchars($umCod, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($lote): ?><span class="badge text-bg-info text-dark me-1">LOTE</span><?php endif; ?>
                <?php if ($serie): ?><span class="badge text-bg-warning text-dark">SERIE</span><?php endif; ?>
                <?php if (!$lote && !$serie): ?><span class="text-muted">Estándar</span><?php endif; ?>
              </td>
              <td>
                <?php if ($activo): ?>
                  <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle px-2 py-1">Activo</span>
                <?php else: ?>
                  <span class="badge rounded-pill text-bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">Inactivo</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <?php if ($canCrear): ?>
                  <button
                    type="button"
                    class="btn btn-outline-primary wms-action-btn btn-editar-articulo me-1"
                    title="Editar"
                    alt="Editar"
                    aria-label="Editar"
                    data-bs-toggle="modal"
                    data-bs-target="#modalArticulo"
                    data-articulo="<?= htmlspecialchars($artCod, ENT_QUOTES, 'UTF-8') ?>"
                    data-descripcion="<?= htmlspecialchars((string) ($row['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-um="<?= htmlspecialchars($umCod, ENT_QUOTES, 'UTF-8') ?>"
                    data-tipo="<?= htmlspecialchars((string) ($row['TipoProducto'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-proveedor="<?= htmlspecialchars((string) ($row['Proveedor'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-categoria="<?= htmlspecialchars((string) ($row['Categoria'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-division="<?= htmlspecialchars((string) ($row['Division'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                    data-lote="<?= $lote ? '1' : '0' ?>"
                    data-serie="<?= $serie ? '1' : '0' ?>"
                    data-activo="<?= $activo ? '1' : '0' ?>"
                  >
                    <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
                  </button>
                <?php endif; ?>

                <?php if ($canEstado): ?>
                  <form method="post" action="/?r=articulos" class="d-inline" onsubmit="return confirm('¿<?= $accionEstadoLabel ?> este artículo?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_estado">
                    <input type="hidden" name="Articulo" value="<?= htmlspecialchars($artCod, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="Activo" value="<?= $activo ? '0' : '1' ?>">
                    <button
                      type="submit"
                      class="wms-switch-btn <?= $activo ? '' : 'is-off' ?>"
                      title="<?= $accionEstadoLabel ?>"
                      alt="<?= $accionEstadoLabel ?>"
                      aria-label="<?= $accionEstadoLabel ?>"
                    >
                      <i class="bi <?= $activo ? 'bi-toggle-on' : 'bi-toggle-off' ?> fs-5" role="img" aria-label="<?= $accionEstadoLabel ?>"></i>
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

  <div class="small text-muted">
    Mostrando <?= count($articulos) ?> de <?= $totalRegistros ?> registros (límite <?= $limit ?>).
  </div>
</div>

<?php if ($canCrear): ?>
  <div class="modal fade" id="modalArticulo" tabindex="-1" aria-labelledby="modalArticuloLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <form method="post" action="/?r=articulos" class="modal-content">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="guardar_articulo">
        <input type="hidden" name="ModoEdicion" id="artModoEdicion" value="0">

        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="modalArticuloLabel">
            <i class="bi bi-box-seam me-1" aria-hidden="true"></i><span id="modalArticuloTitulo">Nuevo Artículo</span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>

        <div class="modal-body row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Artículo *</label>
            <input type="text" name="Articulo" id="artCodigo" class="form-control form-control-sm text-uppercase" maxlength="40" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">UM *</label>
            <input type="text" name="UM" id="artUm" class="form-control form-control-sm text-uppercase" maxlength="20" value="UND" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Tipo Producto *</label>
            <input type="text" name="TipoProducto" id="artTipo" class="form-control form-control-sm text-uppercase" maxlength="30" value="ESTANDAR" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">División</label>
            <input type="text" name="Division" id="artDivision" class="form-control form-control-sm" maxlength="60" placeholder="Farmaco, Consumo...">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Proveedor</label>
            <input type="text" name="Proveedor" id="artProveedor" class="form-control form-control-sm" maxlength="100" placeholder="Makita, SAGA...">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Categoría</label>
            <input type="text" name="Categoria" id="artCategoria" class="form-control form-control-sm" maxlength="80" placeholder="Vitaminas, Cocinas...">
          </div>
          <div class="col-md-12">
            <label class="form-label small fw-semibold">Descripción *</label>
            <input type="text" name="Descripcion" id="artDescripcion" class="form-control form-control-sm" maxlength="250" required>
          </div>
          <div class="col-12 d-flex flex-wrap gap-4 pt-1">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="RequiereLote" id="artLote" value="1">
              <label class="form-check-label small" for="artLote">Requiere Lote (FEFO/PEPS)</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="RequiereSerie" id="artSerie" value="1">
              <label class="form-check-label small" for="artSerie">Requiere Serie</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="Activo" id="artActivo" value="1" checked>
              <label class="form-check-label small" for="artActivo">Activo</label>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-save me-1" aria-hidden="true"></i>Guardar Artículo
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
(() => {
  const panel = document.getElementById('panelCargaMasiva');
  const lbl   = document.getElementById('lblToggleCargaMasiva');
  const btnX  = document.getElementById('btnCerrarCargaMasiva');

  if (panel && lbl && window.bootstrap) {
    const inst = bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false });
    panel.addEventListener('shown.bs.collapse', () => { lbl.textContent = 'Ocultar Carga Masiva'; });
    panel.addEventListener('hidden.bs.collapse', () => { lbl.textContent = 'Carga Masiva'; });
    if (btnX) {
      btnX.addEventListener('click', () => inst.hide());
    }
  }

  const filters = document.querySelectorAll('.wms-col-filter');
  const rows = document.querySelectorAll('#tablaArticulos tbody tr');
  filters.forEach(input => {
    input.addEventListener('input', () => {
      const activeFilters = Array.from(filters).map(f => ({
        col: Number(f.dataset.col),
        val: f.value.trim().toLowerCase()
      })).filter(x => x.val !== '');

      rows.forEach(tr => {
        const tds = tr.querySelectorAll('td');
        if (!tds.length) return;
        const match = activeFilters.every(f => {
          const txt = (tds[f.col]?.textContent || '').toLowerCase();
          return txt.includes(f.val);
        });
        tr.style.display = match ? '' : 'none';
      });
    });
  });

  const btnNuevo = document.getElementById('btnNuevoArticulo');
  if (btnNuevo) {
    btnNuevo.addEventListener('click', () => {
      document.getElementById('artModoEdicion').value = '0';
      document.getElementById('modalArticuloTitulo').textContent = 'Nuevo Artículo';
      const artInput = document.getElementById('artCodigo');
      artInput.readOnly = false;
      artInput.value = '';
      document.getElementById('artUm').value = 'UND';
      document.getElementById('artTipo').value = 'ESTANDAR';
      document.getElementById('artDivision').value = '';
      document.getElementById('artProveedor').value = '';
      document.getElementById('artCategoria').value = '';
      document.getElementById('artDescripcion').value = '';
      document.getElementById('artLote').checked = false;
      document.getElementById('artSerie').checked = false;
      document.getElementById('artActivo').checked = true;
    });
  }

  document.querySelectorAll('.btn-editar-articulo').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('artModoEdicion').value = '1';
      document.getElementById('modalArticuloTitulo').textContent = 'Editar Artículo';
      const artInput = document.getElementById('artCodigo');
      artInput.readOnly = true;
      artInput.value = btn.dataset.articulo || '';
      document.getElementById('artUm').value = btn.dataset.um || 'UND';
      document.getElementById('artTipo').value = btn.dataset.tipo || 'ESTANDAR';
      document.getElementById('artDivision').value = btn.dataset.division || '';
      document.getElementById('artProveedor').value = btn.dataset.proveedor || '';
      document.getElementById('artCategoria').value = btn.dataset.categoria || '';
      document.getElementById('artDescripcion').value = btn.dataset.descripcion || '';
      document.getElementById('artLote').checked = btn.dataset.lote === '1';
      document.getElementById('artSerie').checked = btn.dataset.serie === '1';
      document.getElementById('artActivo').checked = btn.dataset.activo === '1';
    });
  });
})();
</script>