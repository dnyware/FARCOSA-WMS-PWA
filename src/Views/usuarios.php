<?php
declare(strict_types=1);
/** @var string $csrfToken */
/** @var array<int, array<string, mixed>> $roles */
/** @var array<int, array<string, mixed>> $usuarios */
/** @var bool $puedeGestionar */
/** @var ?string $mensaje */
/** @var ?string $error */
$csrfToken = $csrfToken ?? '';
$roles = is_array($roles ?? null) ? $roles : [];
$usuarios = is_array($usuarios ?? null) ? $usuarios : [];
$puedeGestionar = (bool) ($puedeGestionar ?? true);
$mensaje = $mensaje ?? null;
$error = $error ?? null;
$totalUsuarios = count($usuarios);
$activosCount = count(array_filter($usuarios, static fn(array $u): bool => (int) ($u['Activo'] ?? 0) === 1));
ob_start();
?>
<div class="wms-card p-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <h4 class="mb-0 fw-bold">Usuarios del Sistema</h4>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span class="badge rounded-pill text-bg-dark px-3 py-2" title="Usuarios activos sobre el total" data-bs-toggle="tooltip">
        <i class="bi bi-people-fill me-1" aria-hidden="true"></i><?= (int) $activosCount ?> / <?= (int) $totalUsuarios ?>
      </span>
      <a href="/?r=roles" class="btn btn-outline-primary btn-sm btn-icon" title="Roles" aria-label="Roles" data-bs-toggle="tooltip">
        <i class="bi bi-shield-lock" role="img" aria-label="Roles"></i>
      </a>
      <a href="/?r=permisos" class="btn btn-outline-primary btn-sm btn-icon" title="Permisos" aria-label="Permisos" data-bs-toggle="tooltip">
        <i class="bi bi-key" role="img" aria-label="Permisos"></i>
      </a>
      <a href="/?r=home" class="btn btn-outline-secondary btn-sm btn-icon" title="Volver" aria-label="Volver" data-bs-toggle="tooltip">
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

<?php if ($puedeGestionar): ?>
<div class="wms-card p-4 mb-3">
  <div class="fw-semibold mb-3">Nuevo / Editar Usuario</div>
  <form method="post" action="/?r=usuarios" class="row g-3 align-items-end" id="formUsuario">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="usuario_id" id="usuario_id" value="">

    <div class="col-md-2">
      <label class="form-label small text-muted fw-semibold mb-1" for="usuario">Usuario</label>
      <input type="text" class="form-control text-uppercase" id="usuario" name="usuario" maxlength="50" required placeholder="BODEGA01">
    </div>
    <div class="col-md-4">
      <label class="form-label small text-muted fw-semibold mb-1" for="nombre_completo">Nombre completo</label>
      <input type="text" class="form-control" id="nombre_completo" name="nombre_completo" maxlength="150" required placeholder="Nombre del operador">
    </div>
    <div class="col-md-3">
      <label class="form-label small text-muted fw-semibold mb-1" for="role_id">Rol</label>
      <select class="form-select" id="role_id" name="role_id" required>
        <option value="">Seleccione...</option>
        <?php foreach ($roles as $rol): ?>
          <?php $rolActivo = (int) ($rol['Activo'] ?? 0) === 1; ?>
          <option value="<?= (int) $rol['RoleId'] ?>" <?= !$rolActivo ? 'data-inactivo="1"' : '' ?>>
            <?= htmlspecialchars((string) $rol['Codigo'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $rol['Nombre'], ENT_QUOTES, 'UTF-8') ?><?= !$rolActivo ? ' (Inactivo)' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small text-muted fw-semibold mb-1" for="bodega_default">Bodega defecto</label>
      <input type="text" class="form-control text-uppercase" id="bodega_default" name="bodega_default" maxlength="20" placeholder="EJ. F01 / C01">
    </div>

    <div class="col-md-4">
      <label class="form-label small text-muted fw-semibold mb-1" for="correo">Correo</label>
      <input type="email" class="form-control" id="correo" name="correo" maxlength="150" placeholder="usuario@farcosa.com.ni">
    </div>
    <div class="col-md-4">
      <label class="form-label small text-muted fw-semibold mb-1" for="password" id="lblPassword">Contraseña</label>
      <div class="input-group">
        <input type="password" class="form-control" id="password" name="password" minlength="6" autocomplete="new-password" placeholder="Mínimo 6 caracteres">
        <button type="button" class="btn btn-outline-secondary" id="btnTogglePwd" title="Mostrar / ocultar" aria-label="Mostrar u ocultar contraseña" data-bs-toggle="tooltip">
          <i class="bi bi-eye" id="icoPwd" aria-hidden="true"></i>
        </button>
      </div>
    </div>
    <div class="col-md-4 d-flex align-items-end justify-content-between gap-2">
      <div class="form-check mb-1">
        <input class="form-check-input" type="checkbox" id="activo" name="activo" value="1" checked>
        <label class="form-check-label" for="activo">Activo</label>
      </div>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm btn-icon" id="btnLimpiarUsuario" title="Limpiar" aria-label="Limpiar" data-bs-toggle="tooltip">
          <i class="bi bi-eraser-fill" role="img" aria-label="Limpiar"></i>
        </button>
        <button type="submit" class="btn btn-dark btn-sm btn-icon" style="background:#14366b;border-color:#14366b;" title="Guardar" aria-label="Guardar" data-bs-toggle="tooltip">
          <i class="bi bi-floppy-fill" role="img" aria-label="Guardar"></i>
        </button>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="wms-card p-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 px-1">
    <div class="fw-semibold">Catálogo <span class="text-muted fw-normal small ms-1" id="usuariosCounter"><?= (int) $totalUsuarios ?></span></div>
    <div class="d-flex gap-2">
      <select class="form-select form-select-sm" id="filtroEstadoUsuario" style="width:165px;" aria-label="Filtrar por estado">
        <option value="">Todos los estados</option>
        <option value="1">Activos</option>
        <option value="0">Inactivos</option>
      </select>
      <button type="button" class="btn btn-dark btn-sm btn-icon" id="btnLimpiarFiltrosUsuario" title="Limpiar filtros" aria-label="Limpiar filtros" data-bs-toggle="tooltip">
        <i class="bi bi-funnel-fill" role="img" aria-label="Limpiar filtros"></i>
      </button>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="tablaUsuarios">
      <thead class="table-light">
        <tr class="text-uppercase small text-muted">
          <th style="width:65px;">ID</th>
          <th style="width:130px;">Usuario</th>
          <th>Nombre completo</th>
          <th style="width:140px;">Rol</th>
          <th style="width:105px;">Bodega</th>
          <th>Correo</th>
          <th class="text-center" style="width:110px;">Estado</th>
          <?php if ($puedeGestionar): ?>
            <th class="text-end" style="width:110px;">Acciones</th>
          <?php endif; ?>
        </tr>
        <tr class="bg-white">
          <th></th>
          <th><input type="text" class="form-control form-control-sm col-filter-usr" data-col="1" placeholder="Usuario..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-usr" data-col="2" placeholder="Nombre..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-usr" data-col="3" placeholder="Rol..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-usr" data-col="4" placeholder="Bodega..."></th>
          <th><input type="text" class="form-control form-control-sm col-filter-usr" data-col="5" placeholder="Correo..."></th>
          <th></th>
          <?php if ($puedeGestionar): ?>
            <th></th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($usuarios as $usr): ?>
        <?php $esActivo = (int) ($usr['Activo'] ?? 0) === 1; ?>
        <tr data-activo="<?= $esActivo ? '1' : '0' ?>">
          <td class="text-muted"><?= (int) $usr['UsuarioId'] ?></td>
          <td><span class="wms-pill-code"><?= htmlspecialchars((string) $usr['Usuario'], ENT_QUOTES, 'UTF-8') ?></span></td>
          <td class="fw-semibold"><?= htmlspecialchars((string) $usr['NombreCompleto'], ENT_QUOTES, 'UTF-8') ?></td>
          <td><span class="badge text-bg-light border"><?= htmlspecialchars((string) $usr['RolCodigo'], ENT_QUOTES, 'UTF-8') ?></span></td>
          <td><?= htmlspecialchars((string) ($usr['BodegaDefault'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
          <td class="text-muted"><?= htmlspecialchars((string) ($usr['Correo'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
          <td class="text-center">
            <?php if ($esActivo): ?>
              <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3">Activo</span>
            <?php else: ?>
              <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-3">Inactivo</span>
            <?php endif; ?>
          </td>
          <?php if ($puedeGestionar): ?>
            <td class="text-end text-nowrap">
              <button
                type="button"
                class="btn btn-outline-primary btn-sm btn-icon btn-editar-usr"
                title="Editar"
                aria-label="Editar"
                data-bs-toggle="tooltip"
                data-id="<?= (int) $usr['UsuarioId'] ?>"
                data-usuario="<?= htmlspecialchars((string) $usr['Usuario'], ENT_QUOTES, 'UTF-8') ?>"
                data-nombre="<?= htmlspecialchars((string) $usr['NombreCompleto'], ENT_QUOTES, 'UTF-8') ?>"
                data-role-id="<?= (int) $usr['RoleId'] ?>"
                data-bodega="<?= htmlspecialchars((string) ($usr['BodegaDefault'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-correo="<?= htmlspecialchars((string) ($usr['Correo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-activo="<?= $esActivo ? '1' : '0' ?>"
              >
                <i class="bi bi-pencil-square" role="img" aria-label="Editar"></i>
              </button>

              <form method="post" action="/?r=usuarios" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="accion" value="toggle">
                <input type="hidden" name="usuario_id" value="<?= (int) $usr['UsuarioId'] ?>">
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
            </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
const pwdInput = document.getElementById('password');
const lblPwd = document.getElementById('lblPassword');
const icoPwd = document.getElementById('icoPwd');
const btnTogglePwd = document.getElementById('btnTogglePwd');
const btnLimpiarUsuario = document.getElementById('btnLimpiarUsuario');

if (btnTogglePwd && pwdInput && icoPwd) {
  btnTogglePwd.addEventListener('click', () => {
    const isPass = pwdInput.type === 'password';
    pwdInput.type = isPass ? 'text' : 'password';
    icoPwd.className = isPass ? 'bi bi-eye-slash' : 'bi bi-eye';
  });
}

document.querySelectorAll('.btn-editar-usr').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('usuario_id').value = btn.dataset.id;
    document.getElementById('usuario').value = btn.dataset.usuario;
    document.getElementById('nombre_completo').value = btn.dataset.nombre;
    document.getElementById('role_id').value = btn.dataset.roleId;
    document.getElementById('bodega_default').value = btn.dataset.bodega;
    document.getElementById('correo').value = btn.dataset.correo;
    document.getElementById('activo').checked = btn.dataset.activo === '1';
    if (pwdInput && lblPwd) {
      pwdInput.value = '';
      pwdInput.required = false;
      lblPwd.textContent = 'Nueva contraseña (opcional)';
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
});

function resetFormUsuario() {
  const form = document.getElementById('formUsuario');
  if (!form) return;
  document.getElementById('usuario_id').value = '';
  form.reset();
  document.getElementById('activo').checked = true;
  if (pwdInput && lblPwd && icoPwd) {
    pwdInput.type = 'password';
    pwdInput.required = true;
    icoPwd.className = 'bi bi-eye';
    lblPwd.textContent = 'Contraseña';
  }
}

if (btnLimpiarUsuario) {
  btnLimpiarUsuario.addEventListener('click', resetFormUsuario);
}
resetFormUsuario();

const filtroEstadoUsr = document.getElementById('filtroEstadoUsuario');
const colInputsUsr = Array.from(document.querySelectorAll('.col-filter-usr'));
const rowsUsr = Array.from(document.querySelectorAll('#tablaUsuarios tbody tr'));
const counterUsr = document.getElementById('usuariosCounter');

function aplicarFiltrosUsuarios() {
  const estado = filtroEstadoUsr.value;
  let visibles = 0;

  rowsUsr.forEach(tr => {
    const matchEstado = estado === '' || tr.dataset.activo === estado;
    const matchCols = colInputsUsr.every(inp => {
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

  counterUsr.textContent = `${visibles} / ${rowsUsr.length}`;
}

filtroEstadoUsr.addEventListener('change', aplicarFiltrosUsuarios);
colInputsUsr.forEach(inp => inp.addEventListener('input', aplicarFiltrosUsuarios));
document.getElementById('btnLimpiarFiltrosUsuario').addEventListener('click', () => {
  filtroEstadoUsr.value = '';
  colInputsUsr.forEach(inp => { inp.value = ''; });
  aplicarFiltrosUsuarios();
});
</script>
<?php
$contenido = ob_get_clean();
$content = $contenido;
require __DIR__ . '/layout.php';