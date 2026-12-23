<?php
declare(strict_types=1);
/** @var string $csrfToken */
/** @var array<int, array<string, mixed>> $roles */
/** @var array<int, array<string, mixed>> $usuarios */
/** @var array<int, array<string, mixed>> $permisos */
/** @var array<int, int> $rolPermisosIds */
/** @var array<int, int> $usuarioOverrides */
/** @var int $selectedRoleId */
/** @var int $selectedUsuarioId */
/** @var string $tabActiva */
/** @var ?string $mensaje */
/** @var ?string $error */
$csrfToken = $csrfToken ?? '';
$roles = $roles ?? [];
$usuarios = $usuarios ?? [];
$permisos = $permisos ?? [];
$rolPermisosIds = $rolPermisosIds ?? [];
$usuarioOverrides = $usuarioOverrides ?? [];
$selectedRoleId = $selectedRoleId ?? 0;
$selectedUsuarioId = $selectedUsuarioId ?? 0;
$tabActiva = $tabActiva ?? 'rol';
$mensaje = $mensaje ?? null;
$error = $error ?? null;

$porModulo = [];
foreach ($permisos as $p) {
    $porModulo[(string) $p['Modulo']][] = $p;
}
ob_start();
?>
<div class="wms-card p-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <h4 class="mb-0 fw-bold">Permisos y Accesos</h4>
    <div class="d-flex gap-2">
      <a href="/?r=roles" class="btn btn-outline-primary btn-sm btn-icon" title="Roles" aria-label="Roles" data-bs-toggle="tooltip">
        <i class="bi bi-shield-lock" aria-hidden="true"></i>
      </a>
      <a href="/?r=usuarios" class="btn btn-outline-primary btn-sm btn-icon" title="Usuarios" aria-label="Usuarios" data-bs-toggle="tooltip">
        <i class="bi bi-people" aria-hidden="true"></i>
      </a>
      <a href="/?r=home" class="btn btn-outline-secondary btn-sm btn-icon" title="Volver" aria-label="Volver" data-bs-toggle="tooltip">
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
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

<ul class="nav nav-tabs mb-3">
  <li class="nav-item">
    <a class="nav-link <?= $tabActiva === 'rol' ? 'active fw-semibold' : '' ?>" href="/?r=permisos&tab=rol&role_id=<?= $selectedRoleId ?>">
      <i class="bi bi-shield-check me-1" aria-hidden="true"></i>Por Rol
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $tabActiva === 'usuario' ? 'active fw-semibold' : '' ?>" href="/?r=permisos&tab=usuario&usuario_id=<?= $selectedUsuarioId ?>">
      <i class="bi bi-person-gear me-1" aria-hidden="true"></i>Excepciones por Usuario
    </a>
  </li>
</ul>

<?php if ($tabActiva === 'rol'): ?>
  <div class="wms-card p-4">
    <form method="get" action="/" class="row g-2 align-items-end mb-4">
      <input type="hidden" name="r" value="permisos">
      <input type="hidden" name="tab" value="rol">
      <div class="col-md-5">
        <label class="form-label small text-muted fw-semibold mb-1" for="selRoleId">Rol a configurar</label>
        <select class="form-select" id="selRoleId" name="role_id" onchange="this.form.submit()">
          <?php foreach ($roles as $r): ?>
            <option value="<?= (int) $r['RoleId'] ?>" <?= (int) $r['RoleId'] === $selectedRoleId ? 'selected' : '' ?>>
              <?= htmlspecialchars((string) $r['Codigo'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $r['Nombre'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <form method="post" action="/?r=permisos&tab=rol&role_id=<?= $selectedRoleId ?>">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="accion" value="guardar_rol">
      <input type="hidden" name="role_id" value="<?= $selectedRoleId ?>">

      <?php foreach ($porModulo as $modulo => $items): ?>
        <div class="border rounded-3 p-3 mb-3">
          <div class="fw-bold small text-uppercase text-muted mb-2"><?= htmlspecialchars($modulo, ENT_QUOTES, 'UTF-8') ?></div>
          <div class="row g-2">
            <?php foreach ($items as $p): ?>
              <?php $pid = (int) $p['PermisoId']; $checked = in_array($pid, $rolPermisosIds, true); ?>
              <div class="col-md-6">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" id="rp_<?= $pid ?>" name="permisos[]" value="<?= $pid ?>" <?= $checked ? 'checked' : '' ?>>
                  <label class="form-check-label" for="rp_<?= $pid ?>">
                    <span class="wms-pill-code me-1"><?= htmlspecialchars((string) $p['Clave'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="small text-muted"><?= htmlspecialchars((string) ($p['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                  </label>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-dark btn-sm btn-icon" style="background:#14366b;border-color:#14366b;" title="Guardar permisos del rol" aria-label="Guardar permisos del rol" data-bs-toggle="tooltip">
          <i class="bi bi-floppy-fill" aria-hidden="true"></i>
        </button>
      </div>
    </form>
  </div>
<?php else: ?>
  <div class="wms-card p-4">
    <form method="get" action="/" class="row g-2 align-items-end mb-4">
      <input type="hidden" name="r" value="permisos">
      <input type="hidden" name="tab" value="usuario">
      <div class="col-md-5">
        <label class="form-label small text-muted fw-semibold mb-1" for="selUsuarioId">Usuario</label>
        <select class="form-select" id="selUsuarioId" name="usuario_id" onchange="this.form.submit()">
          <?php foreach ($usuarios as $uRow): ?>
            <option value="<?= (int) $uRow['UsuarioId'] ?>" <?= (int) $uRow['UsuarioId'] === $selectedUsuarioId ? 'selected' : '' ?>>
              <?= htmlspecialchars((string) $uRow['Usuario'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $uRow['NombreCompleto'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <form method="post" action="/?r=permisos&tab=usuario&usuario_id=<?= $selectedUsuarioId ?>">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="accion" value="guardar_usuario">
      <input type="hidden" name="usuario_id" value="<?= $selectedUsuarioId ?>">

      <div class="table-responsive mb-3">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr class="text-uppercase small text-muted">
              <th>Permiso</th>
              <th>Descripción</th>
              <th style="width:220px;">Override</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($permisos as $p): ?>
            <?php $pid = (int) $p['PermisoId']; $ov = $usuarioOverrides[$pid] ?? null; ?>
            <tr>
              <td><span class="wms-pill-code"><?= htmlspecialchars((string) $p['Clave'], ENT_QUOTES, 'UTF-8') ?></span></td>
              <td class="text-muted small"><?= htmlspecialchars((string) ($p['Descripcion'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <select class="form-select form-select-sm" name="override[<?= $pid ?>]">
                  <option value="" <?= $ov === null ? 'selected' : '' ?>>Heredar del rol</option>
                  <option value="1" <?= $ov === 1 ? 'selected' : '' ?>>Permitir (forzar)</option>
                  <option value="0" <?= $ov === 0 ? 'selected' : '' ?>>Denegar (bloquear)</option>
                </select>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-dark btn-sm btn-icon" style="background:#14366b;border-color:#14366b;" title="Guardar excepciones" aria-label="Guardar excepciones" data-bs-toggle="tooltip">
          <i class="bi bi-floppy-fill" aria-hidden="true"></i>
        </button>
      </div>
    </form>
  </div>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
$content = $contenido;
require __DIR__ . '/layout.php';