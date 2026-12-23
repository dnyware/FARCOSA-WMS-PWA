<?php
declare(strict_types=1);
/** @var string $csrfToken */
/** @var array<int, array<string, mixed>> $roles */
/** @var ?string $mensaje */
/** @var ?string $error */
$csrfToken = $csrfToken ?? '';
$roles = is_array($roles ?? null) ? $roles : [];
$mensaje = $mensaje ?? null;
$error = $error ?? null;
$totalRoles = count($roles);
$activosCount = count(array_filter($roles, static fn(array $r): bool => (int) ($r['Activo'] ?? 0) === 1));
ob_start();
?>
<div class="wms-card p-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <h4 class="mb-0 fw-bold">Roles del Sistema</h4>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="badge rounded-pill text-bg-dark px-3 py-2" title="Roles activos sobre el total" data-bs-toggle="tooltip">
        <i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= (int) $activosCount ?> / <?= (int) $totalRoles ?>
      </span>
      <a
        href="/?r=usuarios"
        class="btn btn-danger btn-sm btn-icon"
        title="Ir a Usuarios"
        aria-label="Ir a Usuarios"
        data-bs-toggle="tooltip"
      >
        <i class="bi bi-people-fill" role="img" aria-label="Usuarios"></i>
      </a>
      <a
        href="/?r=home"
        class="btn btn-outline-secondary btn-sm btn-icon"
        title="Volver"
        aria-label="Volver"
        data-bs-toggle="tooltip"
      >
        <i class="bi bi-arrow-left" role="img" aria-label="Volver"></i>
      </a>
    </div>
  </div>
</div>

<?php if (!empty($mensaje)): ?>
  <div class="alert alert-success border-0 shadow-sm"><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
  <div class="alert alert-danger border-0 shadow-sm"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="wms-card p-4 mb-3">
  <div class="fw-semibold mb-3">Nuevo / Editar Rol</div>
  <form method="post" action="/?r=roles" class="row g-3 align-items-end" id="formRol">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="role_id" id="role_id" value="">

    <div class="col-md-3">
      <label class="form-label small text-muted fw-semibold mb-1" for="codigo">Código</label>
      <input type="text" class="form-control text-uppercase" id="codigo" name="codigo" maxlength="30" required placeholder="EJ. SUPERVISOR">
    </div>
    <div class="col-md-4">
      <label class="form-label small text-muted fw-semibold mb-1" for="nombre">Nombre</label>
      <input type="text" class="form-control" id="nombre" name="nombre" maxlength="100" required placeholder="Supervisor de Bodega">
    </div>
    <div class="col-md-5">
      <label class="form-label small text-muted fw-semibold mb-1" for="descripcion">Descripción</label>
      <input type="text" class="form-control" id="descripcion" name="descripcion" maxlength="250" placeholder="Alcance funcional del rol">
    </div>

    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
      <div class="form-check m-0">
        <input class="form-check-input" type="checkbox" id="activo" name="activo" value="1" checked>
        <label class="form-check-label" for="activo">Activo</label>
      </div>
      <div class="d-flex gap-2">
        <button
          type="button"
          class="btn btn-outline-secondary btn-sm btn-icon"
          id="btnLimpiarRol"
          title="Limpiar formulario"
          aria-label="Limpiar formulario"
          data-bs-toggle="tooltip"
        >
          <i class="bi bi-eraser-fill" role="img" aria-label="Limpiar"></i>
        </button>
        <button
          type="submit"
          class="btn btn-dark btn-sm btn-icon"
          style="background:#14366b;border-color:#14366b;"
          title="Guardar"
          aria-label="Guardar"
          data-bs-toggle="tooltip"
        >
          <i class="bi bi-floppy-fill" role="img" aria-label="Guardar"></i>
        </button>
      </div>
    </div>
  </form>
</div>

<div class="wms-card p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 px-1">
    <div class="fw-semibold">Catálogo <span class="text-muted fw-normal small ms-1" id="rolesCounter"><?= (int) $totalRoles ?></span></div>
    <div class="d-flex gap-2">
      <select class="form-select form-select-sm" id="filtroEstadoRol" style="width:165px;" aria-label="Filtrar por estado">
        <option value="">Todos los estados</option>
        <option value="1">Activos</option>
        <option value="0">Inactivos</option>
      </select>
      <button
        type="button"
        class="btn btn-dark btn-sm btn-icon"
        id="btnLimpiarFiltrosRol"
        title="Limpiar filtros"
        aria-label="Limpiar filtros"
        data-bs-toggle="tooltip"
      >
        <i class="bi bi-funnel-fill" role="img" aria-label="Limpiar filtros"></i>
      </button>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tablaRoles">
      <thead class="table-light">
        <tr class="text-uppercase small text-muted">
          <th style="width:70px;">ID</th>
          <th style="width:150px;">Código</th>
          <th>Nombre</th>
          <th>Descripción</th>
          <th class="text-center" style="width:110px;">Usuarios</th>
          <th class="text-center" style="width:115px;">Estado</th>
          <th class="text-end" style="width:120px;">Acciones</th>
        </tr>
        <tr class="bg-white">
          <th></th>
          <th><input type="text" class="form-control form-control-sm col-filter-rol" data-col="1" placeholder="Código..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-rol" data-col="2" placeholder="Nombre..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-rol" data-col="3" placeholder="Descripción..."></th>
          <th></th>
          <th></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($roles as $rol): ?>
        <?php $esActivo = (int) ($rol['Activo'] ?? 0) === 1; ?>
        <tr data-activo="<?= $esActivo ? '1' : '0' ?>">
          <td class="text-muted"><?= (int) $rol['RoleId'] ?></td>
          <td><span class="wms-pill-code"><?= htmlspecialchars((string) $rol['Codigo'], ENT_QUOTES, 'UTF-8') ?></span></td>
          <td class="fw-semibold"><?= htmlspecialchars((string) $rol['Nombre'], ENT_QUOTES, 'UTF-8') ?></td>
          <td class="text-muted"><?= htmlspecialchars((string) ($rol['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
          <td class="text-center fw-semibold"><?= (int) ($rol['TotalUsuarios'] ?? 0) ?></td>
          <td class="text-center">
            <?php if ($esActivo): ?>
              <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3">Activo</span>
            <?php else: ?>
              <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-3">Inactivo</span>
            <?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <button
              type="button"
              class="btn btn-outline-primary btn-sm btn-icon btn-editar-rol"
              title="Editar"
              aria-label="Editar"
              data-bs-toggle="tooltip"
              data-id="<?= (int) $rol['RoleId'] ?>"
              data-codigo="<?= htmlspecialchars((string) $rol['Codigo'], ENT_QUOTES, 'UTF-8') ?>"
              data-nombre="<?= htmlspecialchars((string) $rol['Nombre'], ENT_QUOTES, 'UTF-8') ?>"
              data-descripcion="<?= htmlspecialchars((string) ($rol['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
              data-activo="<?= $esActivo ? '1' : '0' ?>"
            >
              <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
            </button>

            <?php if ((string) $rol['Codigo'] !== 'ADMIN'): ?>
              <form method="post" action="/?r=roles" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="toggle">
                <input type="hidden" name="role_id" value="<?= (int) $rol['RoleId'] ?>">
                <input type="hidden" name="nuevo_estado" value="<?= $esActivo ? '0' : '1' ?>">
                <?php $accionToggle = $esActivo ? 'Desactivar' : 'Activar'; ?>
                <button
                  type="submit"
                  class="btn <?= $esActivo ? 'btn-outline-warning' : 'btn-outline-success' ?> btn-sm btn-icon"
                  title="<?= $accionToggle ?>"
                  aria-label="<?= $accionToggle ?>"
                  data-bs-toggle="tooltip"
                >
                  <i class="bi <?= $esActivo ? 'bi-toggle-on' : 'bi-toggle-off' ?>" role="img" aria-label="<?= $accionToggle ?>"></i>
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

<script>
document.querySelectorAll('.btn-editar-rol').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('role_id').value = btn.dataset.id;
    document.getElementById('codigo').value = btn.dataset.codigo;
    document.getElementById('nombre').value = btn.dataset.nombre;
    document.getElementById('descripcion').value = btn.dataset.descripcion;
    document.getElementById('activo').checked = btn.dataset.activo === '1';
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
});

document.getElementById('btnLimpiarRol').addEventListener('click', () => {
  document.getElementById('role_id').value = '';
  document.getElementById('formRol').reset();
  document.getElementById('activo').checked = true;
});

const filtroEstado = document.getElementById('filtroEstadoRol');
const colInputs = Array.from(document.querySelectorAll('.col-filter-rol'));
const rows = Array.from(document.querySelectorAll('#tablaRoles tbody tr'));
const counter = document.getElementById('rolesCounter');

function aplicarFiltrosRoles() {
  const estado = filtroEstado.value;
  let visibles = 0;

  rows.forEach(tr => {
    const matchEstado = estado === '' || tr.dataset.activo === estado;
    const matchCols = colInputs.every(inp => {
      const term = inp.value.trim().toLowerCase();
      if (!term) return true;
      const colIdx = Number(inp.dataset.col);
      const cellText = (tr.children[colIdx]?.textContent || '').toLowerCase();
      return cellText.includes(term);
    });
    const show = matchEstado && matchCols;
    tr.style.display = show ? '' : 'none';
    if (show) visibles++;
  });

  counter.textContent = `${visibles} / ${rows.length}`;
}

filtroEstado.addEventListener('change', aplicarFiltrosRoles);
colInputs.forEach(inp => inp.addEventListener('input', aplicarFiltrosRoles));
document.getElementById('btnLimpiarFiltrosRol').addEventListener('click', () => {
  filtroEstado.value = '';
  colInputs.forEach(inp => { inp.value = ''; });
  aplicarFiltrosRoles();
});
</script>
<?php
$contenido = ob_get_clean();
$content = $contenido;
require __DIR__ . '/layout.php';