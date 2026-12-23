<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - FARCOSA WMS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
  <div class="container" style="max-width: 400px;">
    <div class="card shadow-sm border-0">
      <div class="card-body p-4">
        <h4 class="fw-bold text-center mb-1" style="color:#14366b;">FARCOSA</h4>
        <p class="text-muted text-center small mb-4">Levantamiento de Inventario (PWA)</p>

        <?php if (!empty($error)): ?>
          <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" action="/?r=login">
          <div class="mb-3">
            <label class="form-label">Usuario</label>
            <input type="text" name="usuario" class="form-control" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label">Contraseña</label>
            <input type="password" name="password" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary w-100" style="background:#14366b;border-color:#14366b;">
            Entrar
          </button>
        </form>
      </div>
    </div>
  </div>
</body>
</html>