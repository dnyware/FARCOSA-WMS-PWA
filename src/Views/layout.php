<?php
declare(strict_types=1);

$user = Auth::user();
$currentRoute = (string) ($_GET['r'] ?? 'home');
$title = isset($title) ? (string) $title : 'FARCOSA WMS';
$content = isset($content) ? (string) $content : ($contenido ?? '');

$navItems = [
    ['section' => 'OPERACIÓN'],
    ['route' => 'home', 'label' => 'Inicio / Resumen', 'icon' => 'bi-speedometer2', 'perm' => 'HOME.VER'],
    ['route' => 'conteo', 'label' => 'Conteo Físico', 'icon' => 'bi-clipboard-check', 'perm' => 'CONTEO.VER'],
    ['route' => 'stock', 'label' => 'Stock / Existencias', 'icon' => 'bi-boxes', 'perm' => 'STOCK.VER'],
    ['route' => 'movimientos', 'label' => 'Movimientos', 'icon' => 'bi-arrow-left-right', 'perm' => 'MOV.VER'],

    ['section' => 'SEGURIDAD'],
    ['route' => 'roles', 'label' => 'Roles', 'icon' => 'bi-shield-lock', 'perm' => 'ROLES.VER'],
    ['route' => 'usuarios', 'label' => 'Usuarios', 'icon' => 'bi-people', 'perm' => 'USUARIOS.VER'],
    ['route' => 'permisos', 'label' => 'Permisos', 'icon' => 'bi-key', 'perm' => 'PERMISOS.VER'],

    ['section' => 'PARÁMETROS'],
    ['route' => 'parametros', 'label' => 'Parámetros', 'icon' => 'bi-sliders', 'perm' => 'PARAM.VER'],
    ['route' => 'articulos', 'label' => 'Artículos', 'icon' => 'bi-upc-scan', 'perm' => 'ARTICULOS.VER'],
    ['route' => 'bodegas', 'label' => 'Bodegas y Ubicaciones', 'icon' => 'bi-building', 'perm' => 'BODEGAS.VER'],
    ['route' => 'plantillas', 'label' => 'Plantillas', 'icon' => 'bi-file-earmark-text', 'perm' => 'PLANTILLAS.VER'],
];
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --wms-sidebar-w: 245px;
      --wms-sidebar-mini-w: 68px;
      --wms-navy: #0f2537;
      --wms-navy-2: #16344d;
      --wms-accent: #e11d48;
    }
    body { background: #f1f5f9; color: #0f172a; }
    .wms-shell { display: flex; min-height: 100vh; }
    .wms-sidebar {
      width: var(--wms-sidebar-w);
      flex: 0 0 var(--wms-sidebar-w);
      background: linear-gradient(180deg, var(--wms-navy) 0%, var(--wms-navy-2) 100%);
      color: #e2e8f0;
      display: flex;
      flex-direction: column;
      transition: width 0.2s ease, flex-basis 0.2s ease;
    }
    .wms-shell.sidebar-collapsed .wms-sidebar {
      width: var(--wms-sidebar-mini-w);
      flex: 0 0 var(--wms-sidebar-mini-w);
    }
    .wms-shell.sidebar-collapsed .wms-brand-text,
    .wms-shell.sidebar-collapsed .wms-nav-section,
    .wms-shell.sidebar-collapsed .wms-nav-link span,
    .wms-shell.sidebar-collapsed .wms-user-details {
      display: none;
    }
    .wms-shell.sidebar-collapsed .wms-brand {
      justify-content: center;
      padding: 16px 8px;
    }
    .wms-shell.sidebar-collapsed .wms-nav-link {
      justify-content: center;
      padding: 10px 0;
    }
    .wms-shell.sidebar-collapsed .wms-user-footer {
      flex-direction: column;
      align-items: center;
      gap: 8px;
      padding: 12px 6px;
    }
    .wms-brand {
      padding: 16px;
      border-bottom: 1px solid rgba(255,255,255,.12);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
    }
    .wms-brand-badge {
      background: var(--wms-accent);
      color: #fff;
      font-weight: 700;
      font-size: .72rem;
      padding: 2px 6px;
      border-radius: 4px;
      margin-left: 6px;
    }
    .wms-nav-section {
      font-size: .68rem;
      font-weight: 700;
      letter-spacing: .08em;
      color: #94a3b8;
      padding: 14px 16px 6px;
    }
    .wms-nav-link {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 9px 16px;
      color: #cbd5e1;
      text-decoration: none;
      font-size: .9rem;
      border-left: 3px solid transparent;
    }
    .wms-nav-link:hover { background: rgba(255,255,255,.07); color: #fff; }
    .wms-nav-link.active {
      background: rgba(255,255,255,.14);
      color: #fff;
      font-weight: 600;
      border-left-color: #38bdf8;
    }
    .wms-user-footer {
      border-top: 1px solid rgba(255,255,255,.12);
      color: #cbd5e1;
      padding: 12px 16px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .wms-main { flex: 1 1 auto; min-width: 0; padding: 20px; }
    .wms-card {
      background: #fff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      box-shadow: 0 1px 2px rgba(15,23,42,.04);
    }
    .wms-pill-code {
      display: inline-block;
      background: #0f2537;
      color: #fff;
      font-weight: 700;
      font-size: .72rem;
      padding: 2px 8px;
      border-radius: 6px;
      letter-spacing: .03em;
    }
    @media (max-width: 991.98px) {
      .wms-shell { flex-direction: column; }
      .wms-sidebar,
      .wms-shell.sidebar-collapsed .wms-sidebar { width: 100%; flex: none; }
      .wms-shell.sidebar-collapsed .wms-nav-wrap { display: none; }
    }
  </style>
</head>
<body>
<div class="wms-shell" id="wmsShell">
  <aside class="wms-sidebar">
    <div class="wms-brand">
      <div class="wms-brand-text">
        <div class="fw-bold">FARCOSA <span class="wms-brand-badge">WMS</span></div>
        <div style="color:#94a3b8;font-size:.75rem;">Inventario PWA</div>
      </div>
      <button type="button" class="btn btn-sm btn-outline-light" id="btnToggleSidebar" title="Colapsar menú" aria-label="Colapsar menú">
        <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
      </button>
    </div>
    <nav class="py-2 flex-grow-1 wms-nav-wrap" aria-label="Navegación principal">
      <?php foreach ($navItems as $item): ?>
        <?php if (isset($item['section'])): ?>
          <div class="wms-nav-section"><?= htmlspecialchars($item['section'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php else: ?>
          <?php
            $perm = $item['perm'];
            if ($user !== null && !Auth::can($perm)) {
                continue;
            }
            $route = $item['route'];
            $isActive = ($currentRoute === $route) || ($route === 'bodegas' && $currentRoute === 'ubicaciones');
          ?>
          <a href="/?r=<?= htmlspecialchars($route, ENT_QUOTES, 'UTF-8') ?>"
             class="wms-nav-link <?= $isActive ? 'active' : '' ?>"
             title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>">
            <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
            <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <?php if ($user !== null): ?>
      <div class="small wms-user-footer">
        <div class="wms-user-details min-w-0">
          <div class="fw-semibold text-truncate"><?= htmlspecialchars((string) ($user['Usuario'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
          <div style="font-size:.75rem;color:#94a3b8;" class="text-truncate">
            <?= htmlspecialchars((string) ($user['Rol'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · Bod: <?= htmlspecialchars((string) ($user['BodegaDefault'] ?? 'C01'), ENT_QUOTES, 'UTF-8') ?>
          </div>
        </div>
        <a href="/?r=logout" class="btn btn-sm btn-outline-light flex-shrink-0" title="Cerrar sesión" aria-label="Cerrar sesión">
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
        </a>
      </div>
    <?php endif; ?>
  </aside>
  <main class="wms-main">
    <?= $content ?>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
  const shell = document.getElementById('wmsShell');
  const btn = document.getElementById('btnToggleSidebar');
  const key = 'wms_sidebar_collapsed';
  if (!shell || !btn) return;
  if (localStorage.getItem(key) === '1') {
    shell.classList.add('sidebar-collapsed');
  }
  btn.addEventListener('click', () => {
    shell.classList.toggle('sidebar-collapsed');
    localStorage.setItem(key, shell.classList.contains('sidebar-collapsed') ? '1' : '0');
  });
})();
</script>
</body>
</html>