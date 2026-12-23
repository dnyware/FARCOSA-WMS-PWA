<?php
declare(strict_types=1);
$u = Auth::user() ?? [];
$usuario = (string) ($u['Usuario'] ?? '');
$rol = (string) ($u['Rol'] ?? '');
$bodega = (string) ($u['BodegaDefault'] ?? '');
?>
<div class="wms-card p-4 mb-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h4 class="mb-1 fw-bold">Bienvenido, <?= htmlspecialchars($usuario, ENT_QUOTES, 'UTF-8') ?></h4>
      <div class="text-muted small">
        Rol activo: <span class="badge text-bg-dark"><?= htmlspecialchars($rol, ENT_QUOTES, 'UTF-8') ?></span>
        <?php if ($bodega !== ''): ?>
          <span class="ms-2">Bodega: <span class="wms-pill-code"><?= htmlspecialchars($bodega, ENT_QUOTES, 'UTF-8') ?></span></span>
        <?php endif; ?>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="/?r=usuarios" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-people me-1" aria-hidden="true"></i>Usuarios
      </a>
      <a href="/?r=permisos" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-key me-1" aria-hidden="true"></i>Permisos
      </a>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-md-6">
    <div class="wms-card p-4 h-100">
      <div class="fw-semibold mb-1"><i class="bi bi-sliders me-1" aria-hidden="true"></i>Parámetros</div>
      <div class="text-muted small">Próximamente: configuración general, catálogos y plantillas.</div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="wms-card p-4 h-100">
      <div class="fw-semibold mb-1"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Conteo Móvil</div>
      <div class="text-muted small">Próximamente: toma física, validación FEFO/PEPS y cierres.</div>
    </div>
  </div>
</div>